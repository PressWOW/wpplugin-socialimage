<?php
/**
 * Resolve shared attachment data for frontend image output.
 *
 * @package PressWOW\SocialImage\Frontend
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Frontend;

/**
 * Resolves generated or featured image data for a post with hook-driven invalidation.
 *
 * @phpstan-type ImageData array{
 *     attachment_id:int,
 *     url:string,
 *     secure_url:string,
 *     mime_type:string,
 *     width:int,
 *     height:int,
 *     file_size:int,
 *     source:string
 * }
 */
class Image_Data_Resolver {

	private static int $global_version = 0;

	/** @var array<int, int> */
	private static array $post_versions = array();

	/** @var array<string, array{version: string, data: ImageData|null}> */
	private array $cache = array();

	public function register_hooks(): void {
		self::ensure_invalidation_hooks();
	}

	public function invalidate_post( int $post_id ): void {
		self::bump_post_version( $post_id );
		foreach ( array_keys( $this->cache ) as $key ) {
			if ( str_starts_with( $key, $post_id . ':' ) ) {
				unset( $this->cache[ $key ] );
			}
		}
	}

	public function clear_cache(): void {
		$this->cache = array();
	}

	/** @return ImageData|null */
	public function resolve_for_post( int $post_id, bool $allow_featured_fallback = true, bool $include_file_size = true ): ?array {
		self::ensure_invalidation_hooks();

		$cache_key        = $post_id . ':' . ( $allow_featured_fallback ? '1' : '0' ) . ':' . ( $include_file_size ? '1' : '0' );
		$expected_version = self::$global_version . ':' . ( self::$post_versions[ $post_id ] ?? 0 );

		if ( isset( $this->cache[ $cache_key ] ) && $this->cache[ $cache_key ]['version'] === $expected_version ) {
			return $this->cache[ $cache_key ]['data'];
		}

		$resolved                  = $this->compute_for_post( $post_id, $allow_featured_fallback, $include_file_size );
		$this->cache[ $cache_key ] = array(
			'version' => self::$global_version . ':' . ( self::$post_versions[ $post_id ] ?? 0 ),
			'data'    => $resolved,
		);

		return $resolved;
	}

	/** @return ImageData|null */
	public function resolve_generated_for_post( int $post_id ): ?array {
		return $this->resolve_for_post( $post_id, false, false );
	}

	public function get_generated_image_id( int $post_id ): int {
		$generated_id = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
		if ( ! $generated_id ) {
			return 0;
		}

		if ( false === wp_get_attachment_url( $generated_id ) ) {
			delete_post_meta( $post_id, '_pwsocimg_generated_id' );
			delete_post_meta( $post_id, '_pwsocimg_hash' );
			return 0;
		}

		return $generated_id;
	}

	public function resolve_mime_type( int $attachment_id ): string {
		$mime_type = (string) get_post_mime_type( $attachment_id );
		if ( str_starts_with( $mime_type, 'image/' ) ) {
			return $mime_type;
		}

		$file_path = get_attached_file( $attachment_id );
		if ( is_string( $file_path ) && '' !== $file_path ) {
			$file_type = wp_check_filetype( $file_path, null )['type'] ?? '';
			if ( is_string( $file_type ) && str_starts_with( $file_type, 'image/' ) ) {
				return $file_type;
			}
		}

		return 'image/jpeg';
	}

	public static function handle_meta_mutation( mixed $meta_id, mixed $object_id, mixed $meta_key ): void {
		unset( $meta_id );

		if ( ! is_string( $meta_key ) ) {
			return;
		}

		if ( in_array( $meta_key, array( '_pwsocimg_generated_id', '_thumbnail_id' ), true ) && is_numeric( $object_id ) ) {
			self::bump_post_version( (int) $object_id );
		} elseif ( in_array( $meta_key, array( '_wp_attachment_metadata', '_wp_attached_file' ), true ) ) {
			++self::$global_version;
		}
	}

	public static function handle_post_mutation( mixed $post_id ): void {
		if ( is_numeric( $post_id ) ) {
			self::bump_post_version( (int) $post_id );
		}
	}

	public static function handle_attachment_deleted( mixed $attachment_id ): void {
		unset( $attachment_id );
		++self::$global_version;
	}

	/** @return ImageData|null */
	private function compute_for_post( int $post_id, bool $allow_featured_fallback, bool $include_file_size ): ?array {
		$generated_id  = $this->get_generated_image_id( $post_id );
		$attachment_id = $generated_id > 0
		? $generated_id
		: ( $allow_featured_fallback ? (int) get_post_thumbnail_id( $post_id ) : 0 );

		$image_url = $attachment_id > 0 ? wp_get_attachment_url( $attachment_id ) : false;
		if ( false === $image_url || '' === $image_url ) {
			return null;
		}

		$metadata  = wp_get_attachment_metadata( $attachment_id );
		$width     = is_array( $metadata ) ? (int) ( $metadata['width'] ?? 0 ) : 0;
		$height    = is_array( $metadata ) ? (int) ( $metadata['height'] ?? 0 ) : 0;
		$file_size = is_array( $metadata ) ? (int) ( $metadata['filesize'] ?? 0 ) : 0;

		if ( $width <= 0 || $height <= 0 ) {
			$image_src = wp_get_attachment_image_src( $attachment_id, 'full' );
			if ( is_array( $image_src ) ) {
				$width  = (int) ( $image_src[1] ?? 0 );
				$height = (int) ( $image_src[2] ?? 0 );
			}
		}

		if ( $include_file_size && $file_size <= 0 ) {
			$file_path = get_attached_file( $attachment_id );
			if ( is_string( $file_path ) && '' !== $file_path && file_exists( $file_path ) ) {
				$resolved_size = filesize( $file_path );
				if ( false !== $resolved_size ) {
					$file_size = (int) $resolved_size;
				}
			}
		}

		return array(
			'attachment_id' => $attachment_id,
			'url'           => $image_url,
			'secure_url'    => set_url_scheme( $image_url, 'https' ),
			'mime_type'     => $this->resolve_mime_type( $attachment_id ),
			'width'         => $width,
			'height'        => $height,
			'file_size'     => $file_size,
			'source'        => $generated_id === $attachment_id ? 'generated' : 'featured',
		);
	}

	private static function bump_post_version( int $post_id ): void {
		if ( $post_id > 0 ) {
			self::$post_versions[ $post_id ] = ( self::$post_versions[ $post_id ] ?? 0 ) + 1;
		}
	}

	private static function ensure_invalidation_hooks(): void {
		$hooks = array(
			'added_post_meta'          => array( 'handle_meta_mutation', 3 ),
			'updated_post_meta'        => array( 'handle_meta_mutation', 3 ),
			'deleted_post_meta'        => array( 'handle_meta_mutation', 3 ),
			'save_post'                => array( 'handle_post_mutation', 1 ),
			'delete_post'              => array( 'handle_post_mutation', 1 ),
			'clean_post_cache'         => array( 'handle_post_mutation', 1 ),
			'delete_attachment'        => array( 'handle_attachment_deleted', 1 ),
			'pwsocimg_image_generated' => array( 'handle_post_mutation', 1 ),
		);

		foreach ( $hooks as $hook => $spec ) {
			$callback = array( self::class, $spec[0] );
			if ( false === has_action( $hook, $callback ) ) {
				add_action( $hook, $callback, 10, $spec[1] );
			}
		}
	}
}
