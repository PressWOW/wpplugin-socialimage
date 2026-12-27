<?php
/**
 * Resolve shared attachment data for frontend image output.
 *
 * @package PressWOW\SocialImage\Frontend
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Frontend;

/**
 * Resolves generated or featured image data for a post.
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

	/**
	 * Global mutation counter invalidated when attachment files or metadata change.
	 *
	 * @var int
	 */
	private static int $global_version = 0;

	/**
	 * Per-post mutation counters invalidated when post metadata or caches change.
	 *
	 * @var array<int, int>
	 */
	private static array $post_versions = array();

	/**
	 * Request-scoped memoized resolution entries keyed by post ID and options.
	 *
	 * @var array<string, array{version: string, data: ImageData|null}>
	 */
	private array $cache = array();

	/**
	 * Register post and attachment invalidation hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		self::ensure_invalidation_hooks();
	}

	/**
	 * Invalidate memoized image data for a specific post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function invalidate_post( int $post_id ): void {
		self::bump_post_version( $post_id );
		foreach ( array_keys( $this->cache ) as $key ) {
			if ( str_starts_with( $key, $post_id . ':' ) ) {
				unset( $this->cache[ $key ] );
			}
		}
	}

	/**
	 * Clear all memoized entries held by this instance.
	 *
	 * @return void
	 */
	public function clear_cache(): void {
		$this->cache = array();
	}

	/**
	 * Resolve image data for a post.
	 *
	 * @param int  $post_id                 Post ID.
	 * @param bool $allow_featured_fallback Whether to fall back to the featured image when no generated image exists.
	 * @param bool $include_file_size       Whether to stat disk file size when absent from attachment metadata.
	 * @return ImageData|null
	 */
	public function resolve_for_post( int $post_id, bool $allow_featured_fallback = true, bool $include_file_size = true ): ?array {
		self::ensure_invalidation_hooks();

		$cache_key        = $post_id . ':' . ( $allow_featured_fallback ? '1' : '0' ) . ':' . ( $include_file_size ? '1' : '0' );
		$expected_version = self::$global_version . ':' . ( self::$post_versions[ $post_id ] ?? 0 );

		if ( isset( $this->cache[ $cache_key ] ) && $this->cache[ $cache_key ]['version'] === $expected_version ) {
			return $this->cache[ $cache_key ]['data'];
		}

		$resolved = $this->compute_for_post( $post_id, $allow_featured_fallback, $include_file_size );

		// Recompute version because stale generated meta may have been cleaned up during resolution.
		$final_version             = self::$global_version . ':' . ( self::$post_versions[ $post_id ] ?? 0 );
		$this->cache[ $cache_key ] = array(
			'version' => $final_version,
			'data'    => $resolved,
		);

		return $resolved;
	}

	/**
	 * Resolve only the generated social image for a post, skipping featured fallback and disk stat calls.
	 *
	 * @param int $post_id Post ID.
	 * @return ImageData|null
	 */
	public function resolve_generated_for_post( int $post_id ): ?array {
		return $this->resolve_for_post( $post_id, false, false );
	}

	/**
	 * Compute image metadata for a post without memoization.
	 *
	 * @param int  $post_id                 Post ID.
	 * @param bool $allow_featured_fallback Whether to fall back to featured thumbnail.
	 * @param bool $include_file_size       Whether to stat disk file size when missing from metadata.
	 * @return ImageData|null
	 */
	private function compute_for_post( int $post_id, bool $allow_featured_fallback, bool $include_file_size ): ?array {
		$generated_id = $this->get_generated_image_id( $post_id );

		if ( 0 === $generated_id ) {
			if ( ! $allow_featured_fallback ) {
				return null;
			}

			$attachment_id = (int) get_post_thumbnail_id( $post_id );
		} else {
			$attachment_id = $generated_id;
		}

		if ( ! $attachment_id ) {
			return null;
		}

		$image_url = wp_get_attachment_url( $attachment_id );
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
				$resolved_file_size = filesize( $file_path );
				if ( false !== $resolved_file_size ) {
					$file_size = (int) $resolved_file_size;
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

	/**
	 * Get the generated social image attachment ID for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int Attachment ID, or 0 if not available.
	 */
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

	/**
	 * Resolve the MIME type for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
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

	/**
	 * Invalidate memoized post state when relevant post metadata changes.
	 *
	 * @param mixed $meta_id   Metadata ID.
	 * @param mixed $object_id Post ID.
	 * @param mixed $meta_key  Metadata key.
	 * @return void
	 */
	public static function handle_meta_mutation( mixed $meta_id, mixed $object_id, mixed $meta_key ): void {
		unset( $meta_id );

		if ( ! is_string( $meta_key ) ) {
			return;
		}

		if ( in_array( $meta_key, array( '_pwsocimg_generated_id', '_thumbnail_id' ), true ) && is_numeric( $object_id ) ) {
			self::bump_post_version( (int) $object_id );
			return;
		}

		if ( in_array( $meta_key, array( '_wp_attachment_metadata', '_wp_attached_file' ), true ) ) {
			++self::$global_version;
		}
	}

	/**
	 * Invalidate memoized post state when a post or generated image updates.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public static function handle_post_mutation( mixed $post_id ): void {
		if ( is_numeric( $post_id ) ) {
			self::bump_post_version( (int) $post_id );
		}
	}

	/**
	 * Invalidate cached entries globally when an attachment is deleted.
	 *
	 * @param mixed $attachment_id Deleted attachment ID.
	 * @return void
	 */
	public static function handle_attachment_deleted( mixed $attachment_id ): void {
		unset( $attachment_id );
		++self::$global_version;
	}

	/**
	 * Bump the mutation version for one post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function bump_post_version( int $post_id ): void {
		if ( $post_id > 0 ) {
			self::$post_versions[ $post_id ] = ( self::$post_versions[ $post_id ] ?? 0 ) + 1;
		}
	}

	/**
	 * Ensure post and attachment invalidation hooks are registered in the active hook table.
	 *
	 * @return void
	 */
	private static function ensure_invalidation_hooks(): void {
		if ( false === has_action( 'added_post_meta', array( self::class, 'handle_meta_mutation' ) ) ) {
			add_action( 'added_post_meta', array( self::class, 'handle_meta_mutation' ), 10, 3 );
		}
		if ( false === has_action( 'updated_post_meta', array( self::class, 'handle_meta_mutation' ) ) ) {
			add_action( 'updated_post_meta', array( self::class, 'handle_meta_mutation' ), 10, 3 );
		}
		if ( false === has_action( 'deleted_post_meta', array( self::class, 'handle_meta_mutation' ) ) ) {
			add_action( 'deleted_post_meta', array( self::class, 'handle_meta_mutation' ), 10, 3 );
		}
		if ( false === has_action( 'save_post', array( self::class, 'handle_post_mutation' ) ) ) {
			add_action( 'save_post', array( self::class, 'handle_post_mutation' ), 10, 1 );
		}
		if ( false === has_action( 'delete_post', array( self::class, 'handle_post_mutation' ) ) ) {
			add_action( 'delete_post', array( self::class, 'handle_post_mutation' ), 10, 1 );
		}
		if ( false === has_action( 'clean_post_cache', array( self::class, 'handle_post_mutation' ) ) ) {
			add_action( 'clean_post_cache', array( self::class, 'handle_post_mutation' ), 10, 1 );
		}
		if ( false === has_action( 'delete_attachment', array( self::class, 'handle_attachment_deleted' ) ) ) {
			add_action( 'delete_attachment', array( self::class, 'handle_attachment_deleted' ), 10, 1 );
		}
		if ( false === has_action( 'pwsocimg_image_generated', array( self::class, 'handle_post_mutation' ) ) ) {
			add_action( 'pwsocimg_image_generated', array( self::class, 'handle_post_mutation' ), 10, 1 );
		}
	}
}
