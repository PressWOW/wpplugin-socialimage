<?php
/**
 * Image generator service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Plugin;
use WP_Error;

/**
 * GD-based social image generator compositing template layers onto a 1200x630 JPEG canvas.
 */
class Image_Generator {

	use Color_Trait;

	private const IMAGE_WIDTH  = 1200;
	private const IMAGE_HEIGHT = 630;

	/** @var array<int, int> */
	private static array $suppressed_posts = array();

	/** @var array<int, true> */
	private static array $generating_posts = array();

	public function __construct(
		private Text_Renderer $text_renderer,
		private Shape_Renderer $shape_renderer,
		private Hash_Service $hash_service,
		private Template_Service $template_service,
		private Settings_Repository $settings
	) {}

	public static function is_auto_generation_suppressed( int $post_id ): bool {
		return ( self::$suppressed_posts[ $post_id ] ?? 0 ) > 0;
	}

	public function maybe_generate_on_save( mixed $post_id, mixed $post ): void {
		if ( ! is_numeric( $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}
		$id = (int) $post_id;
		Plugin::cancel_pending_auto_generation( $id );
		$this->maybe_generate_for_post( $id, $post );
	}

	public function maybe_generate_for_post_id( int $post_id ): void {
		if ( $post_id <= 0 || self::is_auto_generation_suppressed( $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post ) {
			$this->maybe_generate_for_post( $post_id, $post );
		}
	}

	public function generate( int $post_id, int $template_id, ?string $precomputed_hash = null ): int|false {
		if ( isset( self::$generating_posts[ $post_id ] ) ) {
			return false;
		}
		self::$generating_posts[ $post_id ] = true;

		try {
			$template = $this->template_service->get_template( $template_id );
			if ( ! $template ) {
				return false;
			}

			$config = $template['config'];
			$image  = imagecreatetruecolor( self::IMAGE_WIDTH, self::IMAGE_HEIGHT );
			if ( false === $image ) {
				return false;
			}

			imagefill( $image, 0, 0, $this->allocate_color( $image, is_string( $config['backgroundColor'] ?? null ) ? $config['backgroundColor'] : '#000000' ) );
			imagealphablending( $image, true );

			$post     = get_post( $post_id );
			$headline = (string) get_post_meta( $post_id, '_pwsocimg_headline', true );
			$thumb_id = null;

			foreach ( is_array( $config['layers'] ?? null ) ? $config['layers'] : array() as $layer ) {
				if ( ! is_array( $layer ) || empty( $layer['visible'] ) ) {
					continue;
				}
				match ( $layer['type'] ?? '' ) {
					'featured_image' => $this->render_image_layer( $image, $layer, $thumb_id ??= (int) get_post_thumbnail_id( $post_id ), true ),
					'image'          => $this->render_image_layer( $image, $layer, (int) ( $layer['imageId'] ?? 0 ), false ),
					'text'           => $this->text_renderer->render( $image, $layer, $this->resolve_placeholder( is_string( $layer['textType'] ?? null ) ? $layer['textType'] : 'title', $post, $headline ) ),
					'shape'          => $this->shape_renderer->render( $image, $layer ),
					default          => null,
				};
			}

			$previous_id = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
			$saved       = $this->save_image( $image, $post_id, $previous_id );
			unset( $image );
			if ( false === $saved ) {
				return false;
			}

			$attachment_id = $saved['attachment_id'];
			update_post_meta( $post_id, '_pwsocimg_generated_id', $attachment_id );
			update_post_meta( $post_id, '_pwsocimg_hash', $precomputed_hash ?? $this->hash_service->compute( $post_id, $template_id, $headline ) );

			if ( $previous_id > 0 && $previous_id !== $attachment_id ) {
				$this->delete_previous_attachment( $previous_id, $saved['file_path'] );
			}

			/**
			 * Fires after a social image has been generated.
			 *
			 * @param int $post_id       Post ID.
			 * @param int $template_id   Template post ID.
			 * @param int $attachment_id Generated image attachment ID.
			 */
			do_action( 'pwsocimg_image_generated', $post_id, $template_id, $attachment_id );

			return $attachment_id;
		} finally {
			unset( self::$generating_posts[ $post_id ] );
		}
	}

	/** @return array{success: bool, post_id: int, template_id: int, attachment_id: int, image_url: string}|WP_Error */
	public function regenerate_for_post( int $post_id, ?int $template_id = null, ?string $headline = null ): array|WP_Error {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'presswow-socialimage' ), array( 'status' => 404 ) );
		}
		if ( ! $this->settings->is_post_type_active( $post->post_type ) ) {
			return new WP_Error( 'post_type_inactive', __( 'Social images are disabled for this post type.', 'presswow-socialimage' ), array( 'status' => 400 ) );
		}
		if ( ! has_post_thumbnail( $post_id ) ) {
			return new WP_Error( 'no_thumbnail', __( 'Post has no featured image.', 'presswow-socialimage' ), array( 'status' => 400 ) );
		}

		Plugin::cancel_pending_auto_generation( $post_id );
		self::$suppressed_posts[ $post_id ] = ( self::$suppressed_posts[ $post_id ] ?? 0 ) + 1;

		try {
			if ( null !== $template_id ) {
				update_post_meta( $post_id, '_pwsocimg_template_id', absint( $template_id ) );
			}
			if ( null !== $headline ) {
				update_post_meta( $post_id, '_pwsocimg_headline', sanitize_text_field( $headline ) );
			}

			$resolved_template_id = $this->template_service->get_template_for_post( $post_id, $post->post_type );
			if ( ! $resolved_template_id ) {
				return new WP_Error( 'no_template', __( 'No template assigned for this post.', 'presswow-socialimage' ), array( 'status' => 400 ) );
			}

			delete_post_meta( $post_id, '_pwsocimg_hash' );
			$attachment_id = $this->generate( $post_id, $resolved_template_id );
			if ( ! $attachment_id ) {
				return new WP_Error( 'generation_failed', __( 'Failed to generate social image.', 'presswow-socialimage' ), array( 'status' => 500 ) );
			}
		} finally {
			if ( --self::$suppressed_posts[ $post_id ] <= 0 ) {
				unset( self::$suppressed_posts[ $post_id ] );
			}
		}

		$image_url = wp_get_attachment_url( $attachment_id );

		return array(
			'success'       => true,
			'post_id'       => $post_id,
			'template_id'   => $resolved_template_id,
			'attachment_id' => $attachment_id,
			'image_url'     => false !== $image_url ? $image_url : '',
		);
	}

	public function needs_regeneration( int $post_id, int $template_id ): bool {
		$stored_hash = (string) get_post_meta( $post_id, '_pwsocimg_hash', true );

		return '' === $stored_hash
		|| $stored_hash !== $this->hash_service->compute( $post_id, $template_id, (string) get_post_meta( $post_id, '_pwsocimg_headline', true ) );
	}

	private function maybe_generate_for_post( int $post_id, \WP_Post $post ): void {
		if (
			self::is_auto_generation_suppressed( $post_id )
			|| isset( self::$generating_posts[ $post_id ] )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| wp_is_post_revision( $post_id )
			|| 'publish' !== $post->post_status
			|| 'pwsocimg_template' === $post->post_type
			|| ! $this->settings->is_auto_generate_enabled( $post->post_type )
		) {
			return;
		}

		$template_id = $this->template_service->get_template_for_post( $post_id, $post->post_type );
		if ( $template_id <= 0 ) {
			return;
		}

		$hash = $this->hash_service->compute( $post_id, $template_id, (string) get_post_meta( $post_id, '_pwsocimg_headline', true ) );
		if ( (string) get_post_meta( $post_id, '_pwsocimg_hash', true ) !== $hash ) {
			$this->generate( $post_id, $template_id, $hash );
		}
	}

	/** @param array<string, mixed> $layer Layer configuration. */
	private function render_image_layer( \GdImage $image, array $layer, int $attachment_id, bool $is_featured ): void {
		$source = $this->load_attachment_image( $attachment_id );
		if ( ! $source ) {
			return;
		}

		$src_w = imagesx( $source );
		$src_h = imagesy( $source );
		$dst_x = (int) ( $layer['x'] ?? 0 );
		$dst_y = (int) ( $layer['y'] ?? 0 );
		$dst_w = (int) ( $layer['width'] ?? ( $is_featured ? self::IMAGE_WIDTH : $src_w ) );
		$dst_h = (int) ( $layer['height'] ?? ( $is_featured ? self::IMAGE_HEIGHT : $src_h ) );

		if ( $dst_w <= 0 || $dst_h <= 0 ) {
			unset( $source );
			return;
		}

		$fit                       = $is_featured ? ( is_string( $layer['fit'] ?? null ) ? $layer['fit'] : 'cover' ) : 'stretch';
		list( $sx, $sy, $sw, $sh ) = array( 0, 0, $src_w, $src_h );
		list( $dx, $dy, $dw, $dh ) = array( $dst_x, $dst_y, $dst_w, $dst_h );
		$src_ratio                 = $src_w / $src_h;
		$dst_ratio                 = $dst_w / $dst_h;

		if ( 'contain' === $fit ) {
			$dw = $src_ratio > $dst_ratio ? $dst_w : max( 1, (int) ( $dst_h * $src_ratio ) );
			$dh = $src_ratio > $dst_ratio ? max( 1, (int) ( $dst_w / $src_ratio ) ) : $dst_h;
			$dx = $dst_x + (int) ( ( $dst_w - $dw ) / 2 );
			$dy = $dst_y + (int) ( ( $dst_h - $dh ) / 2 );
		} elseif ( 'stretch' !== $fit ) {
			$sw = $src_ratio > $dst_ratio ? max( 1, (int) ( $src_h * $dst_ratio ) ) : $src_w;
			$sh = $src_ratio > $dst_ratio ? $src_h : max( 1, (int) ( $src_w / $dst_ratio ) );
			$sx = (int) ( ( $src_w - $sw ) / 2 );
			$sy = (int) ( ( $src_h - $sh ) / 2 );
		}

		imagecopyresampled( $image, $source, $dx, $dy, $sx, $sy, $dw, $dh, $sw, $sh );
		unset( $source );
	}

	private function resolve_placeholder( string $type, ?\WP_Post $post, string $headline ): string {
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}

		$trimmed = trim( $headline );
		$raw     = match ( $type ) {
			'image_headline' => '' !== $trimmed ? $trimmed : get_the_title( $post ),
			'title'          => get_the_title( $post ),
			'date'           => (string) get_the_date( '', $post ),
			'author'         => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'categories'     => implode( ', ', Hash_Service::term_names( $post->ID, 'category' ) ),
			'tags'           => implode( ', ', Hash_Service::term_names( $post->ID, 'post_tag' ) ),
			default          => '',
		};

		return '' !== $raw ? html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
	}

	/** @return array{attachment_id: int, file_path: string}|false */
	private function save_image( \GdImage $image, int $post_id, int $previous_id ): array|false {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
			return false;
		}

		$save_dir = $upload_dir['basedir'] . '/pwsocimg';
		if ( ! is_dir( $save_dir ) && ! wp_mkdir_p( $save_dir ) ) {
			return false;
		}

		$filename  = wp_unique_filename( $save_dir, sprintf( 'social-image-%d-%s.jpg', $post_id, bin2hex( random_bytes( 8 ) ) ) );
		$file_path = $save_dir . '/' . $filename;
		if ( ! imagejpeg( $image, $file_path, $this->settings->jpeg_quality() ) ) {
			return false;
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => sprintf(
					/* translators: %s: Post title */
					__( 'Social Image: %s', 'presswow-socialimage' ),
					get_the_title( $post_id )
				),
				'post_content'   => '',
				'post_status'    => 'inherit',
				'meta_input'     => array( '_pwsocimg_generated' => '1' ),
			),
			$file_path,
			$post_id,
			true
		);

		if ( is_wp_error( $attachment_id ) || ! is_int( $attachment_id ) || $attachment_id <= 0 ) {
			$previous_file = $previous_id > 0 ? get_attached_file( $previous_id ) : false;
			$same_path     = is_string( $previous_file ) && '' !== $previous_file
			&& $this->comparable_path( $previous_file ) === $this->comparable_path( $file_path );
			if ( ! $same_path && file_exists( $file_path ) ) {
				wp_delete_file( $file_path );
			}
			return false;
		}

		$filesize = filesize( $file_path );
		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'      => self::IMAGE_WIDTH,
				'height'     => self::IMAGE_HEIGHT,
				'file'       => _wp_relative_upload_path( $file_path ),
				'filesize'   => false !== $filesize ? (int) $filesize : 0,
				'sizes'      => array(),
				'image_meta' => array(),
			)
		);

		return array(
			'attachment_id' => $attachment_id,
			'file_path'     => $file_path,
		);
	}

	private function delete_previous_attachment( int $previous_id, string $preserved_file_path ): void {
		$preserved = $this->comparable_path( $preserved_file_path );
		$guard     = fn( mixed $file ): mixed => ( is_string( $file ) && '' !== $file && $this->comparable_path( $file ) === $preserved ) ? '' : $file;

		add_filter( 'wp_delete_file', $guard, PHP_INT_MAX );
		try {
			wp_delete_attachment( $previous_id, true );
		} finally {
			remove_filter( 'wp_delete_file', $guard, PHP_INT_MAX );
		}
	}

	private function comparable_path( string $path ): string {
		$resolved = realpath( $path );

		return wp_normalize_path( false !== $resolved ? $resolved : $path );
	}

	private function load_attachment_image( int $attachment_id ): \GdImage|false {
		$file_path = $attachment_id > 0 ? get_attached_file( $attachment_id ) : false;
		if ( ! is_string( $file_path ) || '' === $file_path || ! file_exists( $file_path ) ) {
			return false;
		}

		$mime = wp_check_filetype( $file_path )['type'];

		return match ( is_string( $mime ) && '' !== $mime ? $mime : strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) ) ) {
			'image/jpeg', 'jpg', 'jpeg' => imagecreatefromjpeg( $file_path ),
			'image/png', 'png'          => imagecreatefrompng( $file_path ),
			'image/gif', 'gif'          => imagecreatefromgif( $file_path ),
			'image/webp', 'webp'        => function_exists( 'imagecreatefromwebp' ) ? imagecreatefromwebp( $file_path ) : false,
			'image/avif', 'avif'        => function_exists( 'imagecreatefromavif' ) ? imagecreatefromavif( $file_path ) : false,
			default                     => false,
		};
	}
}
