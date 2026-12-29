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
 * Owns the pwsocimg_settings option, defaults, sanitization, and indexed request memoization.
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

	/** @var array{jpeg_quality: int, twitter_card: string, active_post_types: array<int, string>, enabled_post_types: array<int, string>, default_templates: array<string, int>, custom_fonts: array<int, array{family: string, variants: array<int, array{weight: string, style: string, url: string}>}>}|null */
	private ?array $index = null;

	private int $version = 0;

	public function register_hooks(): void {
		add_action( 'added_option', array( $this, 'handle_change' ), 10, 2 );
		add_action( 'updated_option', array( $this, 'handle_update' ), 10, 3 );
		add_action( 'deleted_option', array( $this, 'handle_delete' ) );
		add_filter( 'wp_default_autoload_value', array( $this, 'filter_default_autoload' ), 10, 2 );
	}

	/** Keep new pwsocimg_settings rows non-autoloaded by default. */
	public function filter_default_autoload( mixed $autoload, mixed $option ): mixed {
		return self::OPTION === $option ? false : $autoload;
	}

	/** @return array<string, mixed> */
	public function all(): array {
		$stored = get_option( self::OPTION, false );
		if ( null === $this->memo || $stored !== $this->memo_source ) {
			$this->hydrate( $stored );
		}

		return $this->memo ?? self::DEFAULTS;
	}

	/** Monotonic cache version incremented whenever stored settings change. */
	public function version(): int {
		$this->all();

		return $this->version;
	}

	public function get( string $key, mixed $default_value = null ): mixed {
		return $this->all()[ $key ] ?? $default_value ?? ( self::DEFAULTS[ $key ] ?? null );
	}

	public function jpeg_quality(): int {
		return $this->indexed()['jpeg_quality'];
	}

	public function twitter_card(): string {
		return $this->indexed()['twitter_card'];
	}

	/** @return array<int, string> */
	public function active_post_types(): array {
		return $this->indexed()['active_post_types'];
	}

	public function is_post_type_active( string $post_type ): bool {
		return in_array( $post_type, $this->indexed()['active_post_types'], true );
	}

	/** @return array<int, string> */
	public function enabled_post_types(): array {
		return $this->indexed()['enabled_post_types'];
	}

	public function is_auto_generate_enabled( string $post_type ): bool {
		return in_array( $post_type, $this->indexed()['enabled_post_types'], true );
	}

	public function default_template( string $post_type ): int {
		return $this->indexed()['default_templates'][ $post_type ] ?? 0;
	}

	/** @return array<int, array{family: string, variants: array<int, array{weight: string, style: string, url: string}>}> */
	public function custom_fonts(): array {
		return $this->indexed()['custom_fonts'];
	}

	/** @return array<string, mixed> */
	public function sanitize( mixed $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$active = $this->sanitize_post_types( $input['active_post_types'] ?? array() );
		$card   = sanitize_key( (string) ( $input['twitter_card'] ?? self::DEFAULTS['twitter_card'] ) );
		$stored = get_option( self::OPTION, array() );

		return array_merge(
			is_array( $stored ) ? $stored : array(),
			array(
				'jpeg_quality'       => max( 10, min( 100, absint( $input['jpeg_quality'] ?? self::DEFAULTS['jpeg_quality'] ) ) ),
				'twitter_card'       => in_array( $card, array( 'summary_large_image', 'summary' ), true ) ? $card : self::DEFAULTS['twitter_card'],
				'active_post_types'  => $active,
				'enabled_post_types' => array_values( array_intersect( $this->sanitize_post_types( $input['enabled_post_types'] ?? array() ), $active ) ),
				'default_templates'  => $this->sanitize_templates( $input['default_templates'] ?? array() ),
				'custom_fonts'       => $this->sanitize_fonts( $input['custom_fonts'] ?? array() ),
			)
		);
	}

	public function handle_change( mixed $option, mixed $value ): void {
		if ( self::OPTION === $option ) {
			$this->hydrate( $value );
		}
	}

	public function handle_update( mixed $option, mixed $old_value, mixed $value ): void {
		unset( $old_value );
		$this->handle_change( $option, $value );
	}

	public function handle_delete( mixed $option ): void {
		if ( self::OPTION === $option ) {
			$this->memo_source = null;
			$this->memo        = null;
			$this->index       = null;
			++$this->version;
		}
	}

	/** @return array{jpeg_quality: int, twitter_card: string, active_post_types: array<int, string>, enabled_post_types: array<int, string>, default_templates: array<string, int>, custom_fonts: array<int, array{family: string, variants: array<int, array{weight: string, style: string, url: string}>}>} */
	private function indexed(): array {
		$this->all();

		return $this->index ?? $this->build_index( self::DEFAULTS );
	}

	private function hydrate( mixed $stored ): void {
		$this->memo_source = $stored;
		$this->memo        = array_merge( self::DEFAULTS, is_array( $stored ) ? $stored : array() );
		$this->index       = $this->build_index( $this->memo );
		++$this->version;
	}

	/**
	 * @param array<string, mixed> $settings Hydrated settings array.
	 * @return array{jpeg_quality: int, twitter_card: string, active_post_types: array<int, string>, enabled_post_types: array<int, string>, default_templates: array<string, int>, custom_fonts: array<int, array{family: string, variants: array<int, array{weight: string, style: string, url: string}>}>}
	 */
	private function build_index( array $settings ): array {
		$active  = $this->normalize_post_types( $settings['active_post_types'] ?? null, array( 'post' ) );
		$enabled = array_values( array_intersect( $this->normalize_post_types( $settings['enabled_post_types'] ?? null, array( 'post' ) ), $active ) );

		$templates = array();
		foreach ( is_array( $settings['default_templates'] ?? null ) ? $settings['default_templates'] : array() as $mapping ) {
			if ( is_array( $mapping ) && is_string( $mapping['post_type'] ?? null ) && ! isset( $templates[ $mapping['post_type'] ] ) ) {
				$templates[ $mapping['post_type'] ] = (int) ( $mapping['template'] ?? 0 );
			}
		}

		$fonts = array();
		foreach ( is_array( $settings['custom_fonts'] ?? null ) ? $settings['custom_fonts'] : array() as $row ) {
			if ( ! is_array( $row ) || ! is_array( $row['variants'] ?? null ) ) {
				continue;
			}
			$family = trim( (string) ( $row['family_name'] ?? '' ) );
			if ( '' === $family ) {
				continue;
			}
			$variants = array();
			foreach ( $row['variants'] as $v ) {
				if ( is_array( $v ) && '' !== (string) ( $v['file'] ?? '' ) ) {
					$variants[] = array(
						'weight' => (string) ( $v['weight'] ?? '400' ),
						'style'  => (string) ( $v['style'] ?? 'normal' ),
						'url'    => (string) $v['file'],
					);
				}
			}
			if ( array() !== $variants ) {
				$fonts[] = array(
					'family'   => $family,
					'variants' => $variants,
				);
			}
		}

		return array(
			'jpeg_quality'       => max( 10, min( 100, (int) ( $settings['jpeg_quality'] ?? 90 ) ) ),
			'twitter_card'       => is_string( $settings['twitter_card'] ?? null ) ? $settings['twitter_card'] : 'summary_large_image',
			'active_post_types'  => $active,
			'enabled_post_types' => $enabled,
			'default_templates'  => $templates,
			'custom_fonts'       => $fonts,
		);
	}

	/** @return array<int, string> */
	private function sanitize_post_types( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values(
			array_unique(
				array_filter(
					array_map( static fn( mixed $pt ): string => sanitize_key( (string) $pt ), $value ),
					static fn( string $slug ): bool => 'attachment' !== $slug && post_type_exists( $slug )
				)
			)
		);
	}

	/** @return array<int, array{post_type: string, template: int}> */
	private function sanitize_templates( mixed $value ): array {
		$mappings = array();
		foreach ( is_array( $value ) ? $value : array() as $post_type => $template_id ) {
			if ( is_array( $template_id ) ) {
				$post_type   = $template_id['post_type'] ?? $post_type;
				$template_id = $template_id['template'] ?? 0;
			}
			$slug = sanitize_key( (string) $post_type );
			$id   = absint( $template_id );
			if ( 'attachment' !== $slug && post_type_exists( $slug ) && Template_Post_Type::POST_TYPE === get_post_type( $id ) ) {
				$mappings[] = array(
					'post_type' => $slug,
					'template'  => $id,
				);
			}
		}

		return $mappings;
	}

	/** @return array<int, array{family_name: string, variants: array<int, array{weight: string, style: string, file: string}>}> */
	private function sanitize_fonts( mixed $value ): array {
		$fonts = array();
		foreach ( is_array( $value ) ? $value : array() as $font ) {
			if ( ! is_array( $font ) || ! is_array( $font['variants'] ?? null ) ) {
				continue;
			}
			$family = sanitize_text_field( (string) ( $font['family_name'] ?? '' ) );
			if ( '' === $family ) {
				continue;
			}

			$variants = array();
			foreach ( $font['variants'] as $v ) {
				if ( ! is_array( $v ) ) {
					continue;
				}
				$file = esc_url_raw( (string) ( $v['file'] ?? '' ), array( 'http', 'https' ) );
				if ( '' === $file ) {
					continue;
				}
				$weight     = (string) ( $v['weight'] ?? '400' );
				$style      = sanitize_key( (string) ( $v['style'] ?? 'normal' ) );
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

	/**
	 * @param array<int, string> $fallback Fallback when value is not an array.
	 * @return array<int, string>
	 */
	private function normalize_post_types( mixed $value, array $fallback ): array {
		return is_array( $value )
		? array_values( array_unique( array_filter( $value, static fn( mixed $pt ): bool => is_string( $pt ) && '' !== $pt ) ) )
		: $fallback;
	}
}
