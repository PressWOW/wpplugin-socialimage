<?php
/**
 * Font resolver service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

use PressWOW\SocialImage\Options\Settings_Repository;

/**
 * Resolves font family names to contained local TTF paths (custom uploads first, bundled Inter fallback).
 */
class Font_Resolver {

	private const BUNDLED_INTER = array(
		'400:normal' => 'Inter-Regular.ttf',
		'700:normal' => 'Inter-Bold.ttf',
		'400:italic' => 'Inter-Italic.ttf',
		'700:italic' => 'Inter-BoldItalic.ttf',
	);

	private const WEIGHT_MAP = array(
		'thin'       => '100',
		'hairline'   => '100',
		'extralight' => '200',
		'ultralight' => '200',
		'light'      => '300',
		'normal'     => '400',
		'regular'    => '400',
		'medium'     => '500',
		'semibold'   => '600',
		'demibold'   => '600',
		'bold'       => '700',
		'extrabold'  => '800',
		'ultrabold'  => '800',
		'black'      => '900',
		'heavy'      => '900',
	);

	private string $fonts_dir;

	/** @var array<int, array{family: string, variants: array<int, array{weight: string, style: string, url: string}>}>|null */
	private ?array $custom_fonts_cache = null;

	/** @var array<string, string> */
	private array $resolved_cache = array();

	/** @var array<int, array{url: string, dir: string}>|null */
	private ?array $allowed_roots_cache = null;

	private string $cache_version = '';

	public function __construct(
		private Settings_Repository $settings
	) {
		$this->fonts_dir = PWSOCIMG_PATH . 'assets/fonts/';
	}

	public function invalidate_cache(): void {
		$this->custom_fonts_cache  = null;
		$this->resolved_cache      = array();
		$this->allowed_roots_cache = null;
		$this->cache_version       = '';
	}

	public function resolve( string $family, string $weight = 'normal', string $style = 'normal' ): string {
		$this->sync_cache_version();
		$key = $family . '|' . $weight . '|' . $style;
		if ( isset( $this->resolved_cache[ $key ] ) ) {
			return $this->resolved_cache[ $key ];
		}

		$clean_family = trim( trim( explode( ',', $family )[0] ), "\"' \t\n\r\0\x0B" );
		$path         = $this->get_custom_font_path( $clean_family, $weight, $style )
		?? $this->get_bundled_font_path( $clean_family, $weight, $style )
		?? $this->fonts_dir . 'Inter-Regular.ttf';

		$this->resolved_cache[ $key ] = $path;

		return $path;
	}

	/** @return array<int, array{family: string, source: string, variants: array<int, array{weight: string, style: string, url: string}>}> */
	public function get_available_fonts(): array {
		$bundled = array();
		foreach ( self::BUNDLED_INTER as $spec => $file ) {
			list( $weight, $style ) = explode( ':', $spec );
			$bundled[]              = array(
				'weight' => $weight,
				'style'  => $style,
				'url'    => PWSOCIMG_URL . 'assets/fonts/' . $file,
			);
		}

		$fonts = array(
			array(
				'family'   => 'Inter',
				'source'   => 'bundled',
				'variants' => $bundled,
			),
		);

		foreach ( $this->get_custom_fonts() as $font ) {
			$fonts[] = array(
				'family'   => $font['family'],
				'source'   => 'custom',
				'variants' => $font['variants'],
			);
		}

		return $fonts;
	}

	public function get_bundled_font_path( string $family, string $weight, string $style ): ?string {
		if ( 'inter' !== strtolower( $family ) ) {
			return null;
		}

		$key  = ( in_array( $this->normalize_weight( $weight ), array( '700', '800', '900' ), true ) ? '700' : '400' )
		. ':' . ( 'italic' === $style ? 'italic' : 'normal' );
		$path = $this->fonts_dir . self::BUNDLED_INTER[ $key ];

		return file_exists( $path ) ? $path : null;
	}

	public function normalize_weight( string $weight ): string {
		$lower = strtolower( $weight );

		return self::WEIGHT_MAP[ $lower ] ?? ( is_numeric( $weight ) ? $weight : '400' );
	}

	private function sync_cache_version(): void {
		$version = get_current_blog_id() . ':' . $this->settings->version();
		if ( $this->cache_version !== $version ) {
			$this->custom_fonts_cache  = $this->settings->custom_fonts();
			$this->resolved_cache      = array();
			$this->allowed_roots_cache = null;
			$this->cache_version       = $version;
		}
	}

	/** @return array<int, array{family: string, variants: array<int, array{weight: string, style: string, url: string}>}> */
	private function get_custom_fonts(): array {
		$this->sync_cache_version();

		return $this->custom_fonts_cache ?? array();
	}

	private function get_custom_font_path( string $family, string $weight, string $style ): ?string {
		$requested_int = (int) $this->normalize_weight( $weight );

		foreach ( $this->get_custom_fonts() as $font ) {
			if ( 0 !== strcasecmp( $font['family'], $family ) ) {
				continue;
			}

			$best_path  = null;
			$best_score = PHP_INT_MAX;

			foreach ( $font['variants'] as $variant ) {
				$path = $this->url_to_path( $variant['url'] );
				if ( null === $path ) {
					continue;
				}
				$score = ( $variant['style'] === $style ? 0 : 10000 ) + abs( (int) $variant['weight'] - $requested_int );
				if ( 0 === $score ) {
					return $path;
				}
				if ( $score < $best_score ) {
					$best_score = $score;
					$best_path  = $path;
				}
			}

			return $best_path;
		}

		return null;
	}

	private function url_to_path( string $url ): ?string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return null;
		}

		$clean = substr( $trimmed, 0, strcspn( $trimmed, '?#' ) );
		$roots = $this->get_allowed_font_roots();

		if ( str_starts_with( $clean, '/' ) ) {
			foreach ( $roots as $root ) {
				$resolved = $this->resolve_contained_ttf( $clean, $root['dir'] );
				if ( null !== $resolved ) {
					return $resolved;
				}
			}
			return null;
		}

		foreach ( $roots as $root ) {
			$base_url = rtrim( $root['url'], '/' ) . '/';
			if ( str_starts_with( $clean, $base_url ) ) {
				$relative = rawurldecode( substr( $clean, strlen( $base_url ) ) );

				return $this->resolve_contained_ttf( rtrim( $root['dir'], '/\\' ) . '/' . ltrim( $relative, '/\\' ), $root['dir'] );
			}
		}

		return null;
	}

	/** @return array<int, array{url: string, dir: string}> */
	private function get_allowed_font_roots(): array {
		if ( null !== $this->allowed_roots_cache ) {
			return $this->allowed_roots_cache;
		}

		$upload_dir = wp_upload_dir();
		$candidates = array(
			array(
				'url' => empty( $upload_dir['error'] ) ? $upload_dir['baseurl'] : '',
				'dir' => empty( $upload_dir['error'] ) ? $upload_dir['basedir'] : '',
			),
			array(
				'url' => get_stylesheet_directory_uri(),
				'dir' => get_stylesheet_directory(),
			),
			array(
				'url' => get_template_directory_uri(),
				'dir' => get_template_directory(),
			),
			array(
				'url' => PWSOCIMG_URL,
				'dir' => PWSOCIMG_PATH,
			),
			array(
				'url' => plugins_url(),
				'dir' => defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '',
			),
		);

		$this->allowed_roots_cache = array_values(
			array_filter( $candidates, static fn( array $root ): bool => '' !== $root['url'] && '' !== $root['dir'] )
		);

		return $this->allowed_roots_cache;
	}

	private function resolve_contained_ttf( string $candidate_path, string $allowed_root ): ?string {
		$real_root = realpath( $allowed_root );
		$real_file = realpath( $candidate_path );
		if ( false === $real_root || false === $real_file || ! is_file( $real_file ) || 'ttf' !== strtolower( pathinfo( $real_file, PATHINFO_EXTENSION ) ) ) {
			return null;
		}

		$normalized_root = rtrim( wp_normalize_path( $real_root ), '/' ) . '/';

		return str_starts_with( wp_normalize_path( $real_file ), $normalized_root ) ? $real_file : null;
	}
}
