<?php
/**
 * Pure PHP unit regression tests that do not require a WordPress DB runtime.
 *
 * @package PressWOW\SocialImage\Tests\Unit
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PressWOW\SocialImage\Plugin;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Shape_Renderer;
use PressWOW\SocialImage\Services\Text_Renderer;

final class Hardening_Unit_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_uninstall_exits_immediately_without_wp_uninstall_plugin_constant(): void {
		$code = <<<'PHP'
<?php
declare( strict_types=1 );
function delete_option( string $option ): bool {
	fwrite( STDERR, 'delete_option_called:' . $option );
	exit( 2 );
}
require __UNINSTALL_PATH__;
exit( 0 );
PHP;

		$result = $this->run_php_snippet(
			$code,
			array( '__UNINSTALL_PATH__' => $this->plugin_dir . '/uninstall.php' )
		);

		self::assertSame( 0, $result['exit_code'], implode( "\n", $result['output'] ) );
		self::assertSame( array(), $result['output'] );
	}

	public function test_uninstall_multisite_iterates_all_sites_and_restores_blog(): void {
		$code = <<<'PHP'
<?php
declare( strict_types=1 );
define( 'WP_UNINSTALL_PLUGIN', 'presswow-socialimage/presswow-socialimage.php' );

class WP_Post {}

$GLOBALS['log']          = array();
$GLOBALS['current_site'] = 1;

function is_multisite(): bool { return true; }
function get_sites( array $args = array() ): array { return array( 1, 2 ); }
function switch_to_blog( int $blog_id ): bool {
	$GLOBALS['current_site'] = $blog_id;
	$GLOBALS['log'][]        = 'switch:' . $blog_id;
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

		$result = $this->run_php_snippet(
			$code,
			array( '__UNINSTALL_PATH__' => $this->plugin_dir . '/uninstall.php' )
		);

		self::assertSame( 0, $result['exit_code'], implode( "\n", $result['output'] ) );
		$events = json_decode( implode( "\n", $result['output'] ), true );
		self::assertIsArray( $events );
		foreach ( array( 'switch:1', 'delete_option:1:pwsocimg_settings', 'delete_meta:1:_pwsocimg_generated_id', 'restore:1', 'switch:2', 'delete_option:2:pwsocimg_settings', 'delete_meta:2:_pwsocimg_generated_id', 'restore:2' ) as $expected ) {
			self::assertContains( $expected, $events );
		}
	}

	/**
	 * @return array<string, array{0: ?string, 1: bool}>
	 */
	public function sfnt_header_cases(): array {
		return array(
			'truetype_00010000' => array( "\x00\x01\x00\x00rest_of_font", true ),
			'apple_true'        => array( 'truerest_of_font', true ),
			'opentype_otto'     => array( 'OTTOrest_of_font', true ),
			'php_spoof'         => array( '<?php echo "evil";', false ),
			'png_spoof'         => array( "\x89PNG\r\n\x1a\n", false ),
			'short_file'        => array( 'abc', false ),
			'empty_file'        => array( '', false ),
			'missing_file'      => array( null, false ),
		);
	}

	/**
	 * @dataProvider sfnt_header_cases
	 */
	public function test_has_valid_sfnt_header_validates_magic_bytes( ?string $contents, bool $expected ): void {
		$path = sys_get_temp_dir() . '/pwsocimg-sfnt-' . bin2hex( random_bytes( 6 ) ) . '.ttf';

		if ( null !== $contents ) {
			file_put_contents( $path, $contents );
		}

		try {
			self::assertSame( $expected, Plugin::has_valid_sfnt_header( $path ) );
		} finally {
			if ( is_file( $path ) ) {
				unlink( $path );
			}
		}
	}

	public function test_has_valid_sfnt_header_accepts_bundled_inter_font(): void {
		self::assertTrue( Plugin::has_valid_sfnt_header( $this->plugin_dir . '/assets/fonts/Inter-Regular.ttf' ) );
	}

	public function test_shape_and_text_renderers_render_guard_zero_dimensions_truncate_utf8_and_measure_once(): void {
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
		$canvas         = imagecreatetruecolor( 320, 180 );
		self::assertInstanceOf( \GdImage::class, $canvas );

		$bg = imagecolorallocate( $canvas, 0, 0, 0 );
		imagefill( $canvas, 0, 0, $bg );
		$before = imagecolorat( $canvas, 20, 20 );

		// Zero-dimension shapes and text boxes return cleanly without errors.
		$shape_renderer->render( $canvas, array( 'shapeType' => 'rectangle', 'width' => 0, 'height' => 50 ) );
		$shape_renderer->render( $canvas, array( 'shapeType' => 'circle', 'width' => 50, 'height' => 0 ) );
		$shape_renderer->render( $canvas, array( 'shapeType' => 'line', 'width' => 0, 'height' => 0 ) );
		$text_renderer->render( $canvas, array( 'width' => 0, 'height' => 50, 'fontSize' => 20 ), 'Hello' );
		$text_renderer->render( $canvas, array( 'width' => 100, 'height' => 0, 'fontSize' => 20 ), 'Hello' );
		$text_renderer->render( $canvas, array( 'width' => 100, 'height' => 50, 'fontSize' => 0 ), 'Hello' );
		$text_renderer->render( $canvas, array( 'width' => 100, 'height' => 50, 'fontSize' => 20, 'lineHeight' => 0 ), 'Hello' );
		self::assertSame( array(), $text_renderer->word_wrap( 'Hello world', 0, $font_path, 100 ) );
		self::assertSame( array(), $text_renderer->truncate_to_fit( array( 'Hello' ), 20, 0, 50, $font_path, 100 ) );

		// Valid shapes modify canvas pixels.
		$shape_renderer->render(
			$canvas,
			array(
				'shapeType'   => 'rectangle',
				'x'           => 10,
				'y'           => 10,
				'width'       => 80,
				'height'      => 40,
				'fillColor'   => '#ff0000',
				'strokeColor' => '#ffffff',
				'strokeWidth' => 2,
				'opacity'     => 1,
			)
		);
		$shape_renderer->render(
			$canvas,
			array(
				'shapeType' => 'circle',
				'x'         => 110,
				'y'         => 10,
				'width'     => 50,
				'height'    => 50,
				'fillColor' => '#00ff00',
				'opacity'   => 0.8,
			)
		);
		$shape_renderer->render(
			$canvas,
			array(
				'shapeType'   => 'line',
				'x'           => 10,
				'y'           => 80,
				'width'       => 150,
				'height'      => 40,
				'strokeColor' => '#0000ff',
				'strokeWidth' => 4,
				'opacity'     => 1,
			)
		);
		self::assertNotSame( $before, imagecolorat( $canvas, 20, 20 ) );
		self::assertNotSame( $before, imagecolorat( $canvas, 135, 35 ) );
		self::assertNotSame( $before, imagecolorat( $canvas, 80, 100 ) );

		// Word wrap, measure, and multibyte UTF-8 truncation preserve valid UTF-8.
		self::assertGreaterThan( 1, count( $text_renderer->word_wrap( 'one two three four five', 14, $font_path, 70 ) ) );
		self::assertGreaterThan( 0, $text_renderer->measure_text( 'PressWOW', 18, $font_path )[0] );

		$truncated = $text_renderer->truncate_to_fit(
			array( 'Zürich Überschrift - überlang', 'Zweite Zeile' ),
			20.0,
			1.2,
			25,
			$font_path,
			140
		);
		self::assertCount( 1, $truncated );
		self::assertStringEndsWith( '...', $truncated[0] );
		self::assertTrue( mb_check_encoding( $truncated[0], 'UTF-8' ) );

		// Shadow + center + underline computes line metrics once (1 wrap + 1 metric call).
		$text_renderer->measure_calls = 0;
		$text_renderer->render(
			$canvas,
			array(
				'x'              => 10,
				'y'              => 100,
				'width'          => 180,
				'height'         => 70,
				'fontSize'       => 16,
				'textAlign'      => 'center',
				'verticalAlign'  => 'bottom',
				'textDecoration' => 'underline',
				'textShadow'     => true,
			),
			'SingleWord'
		);
		self::assertSame( 2, $text_renderer->measure_calls );
	}

	/**
	 * @return array<string, array{0: bool}>
	 */
	public function wp_debug_cases(): array {
		return array(
			'wp_debug_true_logs_and_redacts'    => array( true ),
			'wp_debug_false_silent_and_redacts' => array( false ),
		);
	}

	/**
	 * @dataProvider wp_debug_cases
	 */
	public function test_rest_controller_trait_never_leaks_exception_details_and_gates_error_log( bool $wp_debug ): void {
		$error_log = sys_get_temp_dir() . '/pwsocimg-rest-error-' . bin2hex( random_bytes( 6 ) ) . '.log';
		$code      = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'WP_DEBUG', __WP_DEBUG__ );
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

		try {
			$result = $this->run_php_snippet(
				$code,
				array(
					'__WP_DEBUG__'   => $wp_debug,
					'__ERROR_LOG__'  => $error_log,
					'__TRAIT_PATH__' => $this->plugin_dir . '/src/REST/REST_Controller_Trait.php',
				)
			);

			self::assertSame( 0, $result['exit_code'], implode( "\n", $result['output'] ) );
			$decoded = json_decode( implode( "\n", $result['output'] ), true );
			self::assertIsArray( $decoded );
			self::assertSame( 'test_failed', $decoded['code'] );
			self::assertSame( 500, $decoded['status'] );
			self::assertStringNotContainsString( 'TOP_SECRET_SQL_CREDENTIAL', $decoded['message'] );
			self::assertStringNotContainsString( '.php', $decoded['message'] );

			if ( $wp_debug ) {
				self::assertFileExists( $error_log );
				self::assertStringContainsString( 'TOP_SECRET_SQL_CREDENTIAL', (string) file_get_contents( $error_log ) );
			} else {
				self::assertFalse( is_file( $error_log ) && '' !== (string) file_get_contents( $error_log ) );
			}
		} finally {
			if ( is_file( $error_log ) ) {
				unlink( $error_log );
			}
		}
	}

	/**
	 * Execute a standalone PHP snippet in a subprocess.
	 *
	 * @param string               $code         PHP source template.
	 * @param array<string, mixed> $replacements Placeholder => scalar value map.
	 * @return array{exit_code: int, output: array<int, string>}
	 */
	private function run_php_snippet( string $code, array $replacements ): array {
		$runner = sys_get_temp_dir() . '/pwsocimg-probe-' . bin2hex( random_bytes( 6 ) ) . '.php';

		foreach ( $replacements as $placeholder => $value ) {
			$code = str_replace( $placeholder, var_export( $value, true ), $code );
		}

		file_put_contents( $runner, $code );

		try {
			$output    = array();
			$exit_code = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' 2>&1', $output, $exit_code );

			return array(
				'exit_code' => $exit_code,
				'output'    => $output,
			);
		} finally {
			if ( is_file( $runner ) ) {
				unlink( $runner );
			}
		}
	}
}
