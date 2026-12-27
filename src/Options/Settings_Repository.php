<?php
/**
 * Social Image settings persistence.
 *
 * @package PressWOW\SocialImage
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Options;

use PressWOW\SocialImage\PostTypes\Template_Post_Type;

/**
 * Owns the pwsocimg_settings option and its legacy ACF migration reads.
 */
final class Settings_Repository {

	public const OPTION = 'pwsocimg_settings';

	/** @var array<string, mixed> */
	public const DEFAULTS = array(
		'jpeg_quality'       => 90,
		'twitter_card'       => 'summary_large_image',
		'active_post_types'  => array( 'post' ),
		'enabled_post_types' => array( 'post' ),
		'default_templates'  => array(),
		'custom_fonts'       => array(),
	);

	/** @var array<string, mixed>|null */
	private ?array $memo = null;

	private mixed $memo_source = null;

	private int $version = 0;

	public function register_hooks(): void {
		add_action( 'added_option', array( $this, 'handle_change' ), 10, 2 );
		add_action( 'updated_option', array( $this, 'handle_update' ), 10, 3 );
		add_action( 'deleted_option', array( $this, 'handle_delete' ) );
	}

	public function has_stored_settings(): bool {
		return false !== get_option( self::OPTION, false );
	}

	public function migrate_legacy(): bool {
		if ( $this->has_stored_settings() ) {
			return false;
		}

		$settings          = $this->sanitize( $this->legacy_settings() );
		$added             = add_option( self::OPTION, $settings, '', false );
		$this->memo_source = $settings;
		$this->memo        = $this->hydrate( $settings );
		++$this->version;

		return $added;
	}

	/** @return array<string, mixed> */
	public function all(): array {
		$stored = get_option( self::OPTION, false );
		if ( null === $this->memo || $stored !== $this->memo_source ) {
			$this->memo_source = $stored;
			$this->memo        = $this->hydrate( $stored );
			++$this->version;
		}

		return $this->memo;
	}

	/**
	 * Monotonic cache version incremented whenever stored settings change.
	 */
	public function version(): int {
		$this->all();

		return $this->version;
	}

	public function get( string $key, mixed $default_value = null ): mixed {
		$settings      = $this->all();
		$default_value = $default_value ?? ( self::DEFAULTS[ $key ] ?? null );

		return $settings[ $key ] ?? $default_value;
	}

	public function jpeg_quality(): int {
		return max( 10, min( 100, (int) $this->get( 'jpeg_quality', 90 ) ) );
	}

	public function twitter_card(): string {
		$value = $this->get( 'twitter_card', 'summary_large_image' );

		return is_string( $value ) ? $value : 'summary_large_image';
	}

	/** @return array<int, string> */
	public function active_post_types(): array {
		return $this->normalize_post_types( $this->get( 'active_post_types', array( 'post' ) ), array( 'post' ) );
	}

	public function is_post_type_active( string $post_type ): bool {
		return in_array( $post_type, $this->active_post_types(), true );
	}

	/** @return array<int, string> */
	public function enabled_post_types(): array {
		$types = $this->normalize_post_types( $this->get( 'enabled_post_types', array( 'post' ) ), array( 'post' ) );

		return array_values( array_intersect( $types, $this->active_post_types() ) );
	}

	public function is_auto_generate_enabled( string $post_type ): bool {
		return in_array( $post_type, $this->enabled_post_types(), true );
	}

	public function default_template( string $post_type ): int {
		$mappings = $this->get( 'default_templates', array() );
		if ( ! is_array( $mappings ) ) {
			return 0;
		}
		foreach ( $mappings as $mapping ) {
			if ( is_array( $mapping ) && ( $mapping['post_type'] ?? null ) === $post_type ) {
				return (int) ( $mapping['template'] ?? 0 );
			}
		}

		return 0;
	}

	/**
	 * Get normalized custom font families from settings.
	 *
	 * @return array<int, array{family: string, variants: array<int, array{weight: string, style: string, url: string}>}>
	 */
	public function custom_fonts(): array {
		$raw = $this->get( 'custom_fonts', array() );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$fonts = array();

		foreach ( $raw as $family_row ) {
			if ( ! is_array( $family_row ) ) {
				continue;
			}

			$family_name = trim( (string) ( $family_row['family_name'] ?? '' ) );
			if ( '' === $family_name ) {
				continue;
			}

			$variants     = array();
			$raw_variants = $family_row['variants'] ?? array();

			if ( is_array( $raw_variants ) ) {
				foreach ( $raw_variants as $variant ) {
					if ( ! is_array( $variant ) ) {
						continue;
					}

					$file_url = (string) ( $variant['file'] ?? '' );
					if ( '' === $file_url ) {
						continue;
					}

					$variants[] = array(
						'weight' => (string) ( $variant['weight'] ?? '400' ),
						'style'  => (string) ( $variant['style'] ?? 'normal' ),
						'url'    => $file_url,
					);
				}
			}

			if ( array() !== $variants ) {
				$fonts[] = array(
					'family'   => $family_name,
					'variants' => $variants,
				);
			}
		}

		return $fonts;
	}

	/** @return array<string, mixed> */
	public function sanitize( mixed $input ): array {
		$input              = is_array( $input ) ? $input : array();
		$default_templates  = $this->sanitize_templates( $input['default_templates'] ?? array() );
		$raw_enabled        = $this->sanitize_post_types( $input['enabled_post_types'] ?? array() );
		$has_explicit_types = array_key_exists( 'active_post_types', $input ) || ! empty( $input['_post_types_form'] );

		if ( $has_explicit_types ) {
			$active_post_types  = $this->sanitize_post_types( $input['active_post_types'] ?? array() );
			$enabled_post_types = array_values( array_intersect( $raw_enabled, $active_post_types ) );
		} else {
			$enabled_post_types = $raw_enabled;
			$active_post_types  = $this->derive_active_post_types(
				array(
					'enabled_post_types' => $enabled_post_types,
					'default_templates'  => $default_templates,
				)
			);
		}

		$known = array(
			'jpeg_quality'       => max( 10, min( 100, absint( $input['jpeg_quality'] ?? self::DEFAULTS['jpeg_quality'] ) ) ),
			'twitter_card'       => $this->sanitize_card( $input['twitter_card'] ?? self::DEFAULTS['twitter_card'] ),
			'active_post_types'  => $active_post_types,
			'enabled_post_types' => $enabled_post_types,
			'default_templates'  => $default_templates,
			'custom_fonts'       => $this->sanitize_fonts( $input['custom_fonts'] ?? array() ),
		);

		$stored = $this->stored();
		unset( $stored['_post_types_form'] );

		return array_merge( $stored, $known );
	}

	/**
	 * Read legacy ACF rows in bounded batches as repeater counts become known.
	 *
	 * @return array<string, mixed>
	 */
	public function legacy_settings(): array {
		$head           = get_options(
			array(
				'options_jpeg_quality',
				'options_twitter_card',
				'options_enabled_post_types',
				'options_default_templates',
				'options_custom_fonts',
			)
		);
		$template_count = absint( $head['options_default_templates'] ?? 0 );
		$font_count     = absint( $head['options_custom_fonts'] ?? 0 );
		$names          = array();
		for ( $index = 0; $index < $template_count; ++$index ) {
			$names[] = "options_default_templates_{$index}_post_type";
			$names[] = "options_default_templates_{$index}_template";
		}
		for ( $family = 0; $family < $font_count; ++$family ) {
			$names[] = "options_custom_fonts_{$family}_family_name";
			$names[] = "options_custom_fonts_{$family}_variants";
		}
		$rows          = array() === $names ? array() : get_options( $names );
		$variant_names = array();
		for ( $family = 0; $family < $font_count; ++$family ) {
			$count = absint( $rows[ "options_custom_fonts_{$family}_variants" ] ?? 0 );
			for ( $variant = 0; $variant < $count; ++$variant ) {
				$prefix          = "options_custom_fonts_{$family}_variants_{$variant}_";
				$variant_names[] = $prefix . 'weight';
				$variant_names[] = $prefix . 'style';
				$variant_names[] = $prefix . 'file';
			}
		}
		$variant_rows = array() === $variant_names ? array() : get_options( $variant_names );

		$templates = array();
		for ( $index = 0; $index < $template_count; ++$index ) {
			$templates[] = array(
				'post_type' => (string) ( $rows[ "options_default_templates_{$index}_post_type" ] ?? '' ),
				'template'  => absint( $rows[ "options_default_templates_{$index}_template" ] ?? 0 ),
			);
		}
		$fonts = array();
		for ( $family = 0; $family < $font_count; ++$family ) {
			$variants = array();
			$count    = absint( $rows[ "options_custom_fonts_{$family}_variants" ] ?? 0 );
			for ( $variant = 0; $variant < $count; ++$variant ) {
				$prefix     = "options_custom_fonts_{$family}_variants_{$variant}_";
				$file       = $variant_rows[ $prefix . 'file' ] ?? '';
				$file_url   = is_numeric( $file ) ? wp_get_attachment_url( absint( $file ) ) : (string) $file;
				$variants[] = array(
					'weight' => (string) ( $variant_rows[ $prefix . 'weight' ] ?? '400' ),
					'style'  => (string) ( $variant_rows[ $prefix . 'style' ] ?? 'normal' ),
					'file'   => is_string( $file_url ) ? $file_url : '',
				);
			}
			$fonts[] = array(
				'family_name' => (string) ( $rows[ "options_custom_fonts_{$family}_family_name" ] ?? '' ),
				'variants'    => $variants,
			);
		}

		return array(
			'jpeg_quality'       => false !== ( $head['options_jpeg_quality'] ?? false ) ? $head['options_jpeg_quality'] : self::DEFAULTS['jpeg_quality'],
			'twitter_card'       => false !== ( $head['options_twitter_card'] ?? false ) ? $head['options_twitter_card'] : self::DEFAULTS['twitter_card'],
			'enabled_post_types' => false !== ( $head['options_enabled_post_types'] ?? false ) ? $head['options_enabled_post_types'] : self::DEFAULTS['enabled_post_types'],
			'default_templates'  => $templates,
			'custom_fonts'       => $fonts,
		);
	}

	public function handle_change( mixed $option, mixed $value ): void {
		if ( is_string( $option ) && self::OPTION === $option ) {
			$this->memo_source = $value;
			$this->memo        = $this->hydrate( $value );
			++$this->version;
		}
	}

	public function handle_update( mixed $option, mixed $old_value, mixed $value ): void {
		unset( $old_value );
		$this->handle_change( $option, $value );
	}

	public function handle_delete( mixed $option ): void {
		if ( is_string( $option ) && self::OPTION === $option ) {
			$this->memo_source = null;
			$this->memo        = null;
			++$this->version;
		}
	}

	private function sanitize_card( mixed $value ): string {
		$value = sanitize_key( (string) $value );

		return in_array( $value, array( 'summary_large_image', 'summary' ), true ) ? $value : self::DEFAULTS['twitter_card'];
	}

	/** @return array<int, string> */
	private function sanitize_post_types( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$types = array();
		foreach ( $value as $post_type ) {
			$post_type = sanitize_key( (string) $post_type );
			if ( 'attachment' !== $post_type && post_type_exists( $post_type ) ) {
				$types[] = $post_type;
			}
		}

		return array_values( array_unique( $types ) );
	}

	/** @return array<int, array{post_type: string, template: int}> */
	private function sanitize_templates( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$mappings = array();
		foreach ( $value as $post_type => $template_id ) {
			if ( is_array( $template_id ) ) {
				$post_type   = $template_id['post_type'] ?? $post_type;
				$template_id = $template_id['template'] ?? 0;
			}
			$post_type   = sanitize_key( (string) $post_type );
			$template_id = absint( $template_id );
			if ( post_type_exists( $post_type ) && 'attachment' !== $post_type && Template_Post_Type::POST_TYPE === get_post_type( $template_id ) ) {
				$mappings[] = array(
					'post_type' => $post_type,
					'template'  => $template_id,
				);
			}
		}

		return $mappings;
	}

	/** @return array<int, array<string, mixed>> */
	private function sanitize_fonts( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$fonts = array();
		foreach ( $value as $font ) {
			if ( ! is_array( $font ) ) {
				continue;
			}
			$family = sanitize_text_field( (string) ( $font['family_name'] ?? '' ) );
			if ( '' === $family ) {
				continue;
			}
			$variants = array();
			foreach ( is_array( $font['variants'] ?? null ) ? $font['variants'] : array() as $variant ) {
				if ( ! is_array( $variant ) ) {
					continue;
				}
				$file = esc_url_raw( (string) ( $variant['file'] ?? '' ), array( 'http', 'https' ) );
				if ( '' === $file ) {
					continue;
				}
				$weight     = (string) ( $variant['weight'] ?? '400' );
				$style      = sanitize_key( (string) ( $variant['style'] ?? 'normal' ) );
				$variants[] = array(
					'weight' => in_array( $weight, array( '300', '400', '500', '600', '700', '900' ), true ) ? $weight : '400',
					'style'  => in_array( $style, array( 'normal', 'italic' ), true ) ? $style : 'normal',
					'file'   => $file,
				);
			}
			if ( array() !== $variants ) {
				$fonts[] = array(
					'family_name' => $family,
					'variants'    => $variants,
				);
			}
		}

		return $fonts;
	}

	/** @return array<string, mixed> */
	private function stored(): array {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Merge stored option rows with defaults and derive active post types for pre-4.1.0 options.
	 *
	 * @param mixed $stored Raw option value.
	 * @return array<string, mixed>
	 */
	private function hydrate( mixed $stored ): array {
		$raw    = is_array( $stored ) ? $stored : array();
		$merged = array_merge( self::DEFAULTS, $raw );

		if ( ! array_key_exists( 'active_post_types', $raw ) ) {
			$merged['active_post_types'] = $this->derive_active_post_types( $merged );
		}

		return $merged;
	}

	/**
	 * Normalize a stored list of post type slugs.
	 *
	 * @param mixed             $value    Stored value.
	 * @param array<int,string> $fallback Fallback when value is not an array.
	 * @return array<int, string>
	 */
	private function normalize_post_types( mixed $value, array $fallback ): array {
		if ( ! is_array( $value ) ) {
			return $fallback;
		}

		return array_values(
			array_unique(
				array_filter(
					$value,
					static fn( mixed $post_type ): bool => is_string( $post_type ) && '' !== $post_type
				)
			)
		);
	}

	/**
	 * Derive active post types from legacy auto-generation and default-template settings.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return array<int, string>
	 */
	private function derive_active_post_types( array $settings ): array {
		$active = array();

		if ( is_array( $settings['enabled_post_types'] ?? null ) ) {
			foreach ( $settings['enabled_post_types'] as $post_type ) {
				if ( is_string( $post_type ) && '' !== $post_type ) {
					$active[] = $post_type;
				}
			}
		}

		if ( is_array( $settings['default_templates'] ?? null ) ) {
			foreach ( $settings['default_templates'] as $post_type => $mapping ) {
				if ( is_array( $mapping ) ) {
					$slug        = $mapping['post_type'] ?? $post_type;
					$template_id = absint( $mapping['template'] ?? 0 );
				} else {
					$slug        = $post_type;
					$template_id = absint( $mapping );
				}

				if ( is_string( $slug ) && '' !== $slug && $template_id > 0 ) {
					$active[] = $slug;
				}
			}
		}

		return array_values( array_unique( $active ) );
	}
}
