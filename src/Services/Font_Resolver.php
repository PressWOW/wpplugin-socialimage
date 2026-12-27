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
 * Resolves font family names to TTF file paths.
 *
 * Checks custom uploaded fonts first, falls back to bundled Inter fonts.
 */
class Font_Resolver {

	/**
	 * Bundled font directory path.
	 *
	 * @var string
	 */
	private string $fonts_dir;

	/**
	 * Cached list of custom fonts from settings.
	 *
	 * @var array<array{family: string, variants: array<array{weight: string, style: string, url: string}>}>|null
	 */
	private ?array $custom_fonts_cache = null;

	/**
	 * Settings repository version associated with the cached font list.
	 *
	 * @var int
	 */
	private int $custom_fonts_cache_version = -1;

	/**
	 * Constructor.
	 *
	 * @param Settings_Repository $settings Settings repository.
	 */
	public function __construct(
		private Settings_Repository $settings
	) {
		$this->fonts_dir = PWSOCIMG_PATH . 'assets/fonts/';
	}

	/**
	 * Register option mutation hooks for cache invalidation.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'added_option', array( $this, 'handle_option_change' ) );
		add_action( 'updated_option', array( $this, 'handle_option_change' ) );
		add_action( 'deleted_option', array( $this, 'handle_option_change' ) );
	}

	/**
	 * Invalidate cached custom fonts when plugin settings change.
	 *
	 * @param mixed $option Option name.
	 * @return void
	 */
	public function handle_option_change( mixed $option ): void {
		if ( is_string( $option ) && Settings_Repository::OPTION === $option ) {
			$this->invalidate_cache();
		}
	}

	/**
	 * Clear the cached custom font list.
	 *
	 * @return void
	 */
	public function invalidate_cache(): void {
		$this->custom_fonts_cache         = null;
		$this->custom_fonts_cache_version = -1;
	}

	/**
	 * Resolve a font family + weight + style to a TTF file path.
	 *
	 * @param string $family Font family name (e.g. "Roboto").
	 * @param string $weight Font weight (e.g. "bold", "normal", "400", "700").
	 * @param string $style  Font style ("normal" or "italic").
	 * @return string Absolute path to TTF file.
	 */
	public function resolve( string $family, string $weight = 'normal', string $style = 'normal' ): string {
		$family = $this->normalize_family_name( $family );

		// Try custom uploaded fonts first.
		$custom_path = $this->get_custom_font_path( $family, $weight, $style );
		if ( $custom_path && file_exists( $custom_path ) ) {
			return $custom_path;
		}

		// Fall back to bundled fonts.
		$bundled = $this->get_bundled_font_path( $family, $weight, $style );
		if ( $bundled && file_exists( $bundled ) ) {
			return $bundled;
		}

		// Ultimate fallback: bundled Inter Regular.
		return $this->fonts_dir . 'Inter-Regular.ttf';
	}

	/**
	 * Get available font families for the editor dropdown.
	 *
	 * Returns bundled Inter + custom uploaded fonts with variant URLs
	 * for @font-face injection.
	 *
	 * @return array<array{family: string, source: string, variants: array<array{weight: string, style: string, url: string}>}>
	 */
	public function get_available_fonts(): array {
		$fonts = array();

		// Bundled Inter (always available).
		$fonts[] = array(
			'family'   => 'Inter',
			'source'   => 'bundled',
			'variants' => array(
				array(
					'weight' => '400',
					'style'  => 'normal',
					'url'    => PWSOCIMG_URL . 'assets/fonts/Inter-Regular.ttf',
				),
				array(
					'weight' => '700',
					'style'  => 'normal',
					'url'    => PWSOCIMG_URL . 'assets/fonts/Inter-Bold.ttf',
				),
				array(
					'weight' => '400',
					'style'  => 'italic',
					'url'    => PWSOCIMG_URL . 'assets/fonts/Inter-Italic.ttf',
				),
				array(
					'weight' => '700',
					'style'  => 'italic',
					'url'    => PWSOCIMG_URL . 'assets/fonts/Inter-BoldItalic.ttf',
				),
			),
		);

		// Custom uploaded fonts.
		$custom = $this->get_custom_fonts();
		foreach ( $custom as $font ) {
			$fonts[] = array(
				'family'   => $font['family'],
				'source'   => 'custom',
				'variants' => $font['variants'],
			);
		}

		return $fonts;
	}

	/**
	 * Normalize a CSS font-family value to a clean family name.
	 *
	 * Strips CSS quotes and fallback stacks (e.g. "'Open Sans', serif" → "Open Sans").
	 *
	 * @param string $family Raw font-family value.
	 * @return string Cleaned family name.
	 */
	private function normalize_family_name( string $family ): string {
		// Take only the first family from a comma-separated fallback stack.
		if ( str_contains( $family, ',' ) ) {
			$family = explode( ',', $family )[0];
		}

		// Strip surrounding CSS quotes (single or double).
		$family = trim( $family );
		$family = trim( $family, "\"'" );

		return trim( $family );
	}

	/**
	 * Get TTF path from custom uploaded fonts.
	 *
	 * @param string $family Font family name.
	 * @param string $weight Font weight.
	 * @param string $style  Font style.
	 * @return string|null Path to TTF file, or null if not found.
	 */
	private function get_custom_font_path( string $family, string $weight, string $style ): ?string {
		$custom            = $this->get_custom_fonts();
		$normalized_weight = $this->normalize_weight( $weight );
		$requested_int     = (int) $normalized_weight;

		foreach ( $custom as $font ) {
			if ( 0 !== strcasecmp( $font['family'], $family ) ) {
				continue;
			}

			$best_path     = null;
			$best_distance = PHP_INT_MAX;

			// First pass: match by both weight and style.
			foreach ( $font['variants'] as $variant ) {
				if ( $variant['style'] !== $style ) {
					continue;
				}

				$path = $this->url_to_path( $variant['url'] );
				if ( ! $path || ! file_exists( $path ) ) {
					continue;
				}

				$variant_weight = (int) $variant['weight'];

				// Exact match.
				if ( $variant_weight === $requested_int ) {
					return $path;
				}

				// Track closest weight as fallback.
				$distance = abs( $variant_weight - $requested_int );
				if ( $distance < $best_distance ) {
					$best_distance = $distance;
					$best_path     = $path;
				}
			}

			if ( null !== $best_path ) {
				return $best_path;
			}

			// Second pass: fall back to any style if the requested style has no variants.
			foreach ( $font['variants'] as $variant ) {
				$path = $this->url_to_path( $variant['url'] );
				if ( ! $path || ! file_exists( $path ) ) {
					continue;
				}

				$variant_weight = (int) $variant['weight'];
				$distance       = abs( $variant_weight - $requested_int );
				if ( $distance < $best_distance ) {
					$best_distance = $distance;
					$best_path     = $path;
				}
			}

			return $best_path;
		}

		return null;
	}

	/**
	 * Get bundled font file path.
	 *
	 * @param string $family Font family name.
	 * @param string $weight Font weight.
	 * @param string $style  Font style.
	 * @return string|null Path to TTF file, or null if not available.
	 */
	public function get_bundled_font_path( string $family, string $weight, string $style ): ?string {
		// Only Inter is bundled.
		if ( 'inter' !== strtolower( $family ) ) {
			return null;
		}

		$is_bold   = in_array( $this->normalize_weight( $weight ), array( '700', '800', '900' ), true );
		$is_italic = 'italic' === $style;

		$filename = match ( true ) {
			$is_bold && $is_italic => 'Inter-BoldItalic.ttf',
			$is_bold               => 'Inter-Bold.ttf',
			$is_italic             => 'Inter-Italic.ttf',
			default                => 'Inter-Regular.ttf',
		};

		$path = $this->fonts_dir . $filename;
		return file_exists( $path ) ? $path : null;
	}

	/**
	 * Get custom fonts from settings (cached and invalidated on settings mutations).
	 *
	 * @return array<array{family: string, variants: array<array{weight: string, style: string, url: string}>}>
	 */
	private function get_custom_fonts(): array {
		$version = $this->settings->version();
		if ( null !== $this->custom_fonts_cache && $this->custom_fonts_cache_version === $version ) {
			return $this->custom_fonts_cache;
		}

		$this->custom_fonts_cache         = $this->settings->custom_fonts();
		$this->custom_fonts_cache_version = $version;

		return $this->custom_fonts_cache;
	}

	/**
	 * Normalize font weight to numeric value.
	 *
	 * @param string $weight Weight name or number.
	 * @return string Numeric weight string.
	 */
	public function normalize_weight( string $weight ): string {
		return match ( strtolower( $weight ) ) {
			'thin', 'hairline'             => '100',
			'extralight', 'ultralight'     => '200',
			'light'                        => '300',
			'normal', 'regular'            => '400',
			'medium'                       => '500',
			'semibold', 'demibold'         => '600',
			'bold'                         => '700',
			'extrabold', 'ultrabold'       => '800',
			'black', 'heavy'               => '900',
			default                        => is_numeric( $weight ) ? $weight : '400',
		};
	}

	/**
	 * Convert a URL or path to a local TTF file contained within allowed roots.
	 *
	 * @param string $url Font file URL or path.
	 * @return string|null Contained local TTF path, or null when disallowed or unresolvable.
	 */
	private function url_to_path( string $url ): ?string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return null;
		}

		// Strip query string and fragment before resolving local paths.
		$clean_url     = substr( $trimmed, 0, strcspn( $trimmed, '?#' ) );
		$allowed_roots = $this->get_allowed_font_roots();

		if ( str_starts_with( $clean_url, '/' ) ) {
			foreach ( $allowed_roots as $root ) {
				$resolved = $this->resolve_contained_ttf( $clean_url, $root['dir'] );
				if ( null !== $resolved ) {
					return $resolved;
				}
			}

			return null;
		}

		foreach ( $allowed_roots as $root ) {
			$base_url = rtrim( $root['url'], '/' ) . '/';
			if ( ! str_starts_with( $clean_url, $base_url ) ) {
				continue;
			}

			$relative  = rawurldecode( substr( $clean_url, strlen( $base_url ) ) );
			$candidate = rtrim( $root['dir'], '/\\' ) . '/' . ltrim( $relative, '/\\' );

			return $this->resolve_contained_ttf( $candidate, $root['dir'] );
		}

		return null;
	}

	/**
	 * Return allowed base URL to directory root pairs for font resolution.
	 *
	 * @return array<int, array{url: string, dir: string}>
	 */
	private function get_allowed_font_roots(): array {
		$roots      = array();
		$upload_dir = wp_upload_dir();

		if ( empty( $upload_dir['error'] ) && '' !== $upload_dir['baseurl'] && '' !== $upload_dir['basedir'] ) {
			$roots[] = array(
				'url' => $upload_dir['baseurl'],
				'dir' => $upload_dir['basedir'],
			);
		}

		$stylesheet_url = get_stylesheet_directory_uri();
		$stylesheet_dir = get_stylesheet_directory();
		if ( '' !== $stylesheet_url && '' !== $stylesheet_dir ) {
			$roots[] = array(
				'url' => $stylesheet_url,
				'dir' => $stylesheet_dir,
			);
		}

		$template_url = get_template_directory_uri();
		$template_dir = get_template_directory();
		if ( '' !== $template_url && '' !== $template_dir ) {
			$roots[] = array(
				'url' => $template_url,
				'dir' => $template_dir,
			);
		}

		$roots[] = array(
			'url' => PWSOCIMG_URL,
			'dir' => PWSOCIMG_PATH,
		);

		$plugins_url = plugins_url();
		if ( '' !== $plugins_url && defined( 'WP_PLUGIN_DIR' ) && '' !== WP_PLUGIN_DIR ) {
			$roots[] = array(
				'url' => $plugins_url,
				'dir' => WP_PLUGIN_DIR,
			);
		}

		return $roots;
	}

	/**
	 * Verify that a candidate font path resolves via realpath inside an allowed root and is a TTF file.
	 *
	 * @param string $candidate_path Candidate local file path.
	 * @param string $allowed_root   Allowed root directory.
	 * @return string|null Canonical TTF path, or null on containment or extension failure.
	 */
	private function resolve_contained_ttf( string $candidate_path, string $allowed_root ): ?string {
		$real_root = realpath( $allowed_root );
		$real_file = realpath( $candidate_path );

		if ( false === $real_root || false === $real_file || ! is_file( $real_file ) ) {
			return null;
		}

		if ( 'ttf' !== strtolower( pathinfo( $real_file, PATHINFO_EXTENSION ) ) ) {
			return null;
		}

		$normalized_root = rtrim( wp_normalize_path( $real_root ), '/' ) . '/';
		$normalized_file = wp_normalize_path( $real_file );

		if ( ! str_starts_with( $normalized_file, $normalized_root ) ) {
			return null;
		}

		return $real_file;
	}
}
