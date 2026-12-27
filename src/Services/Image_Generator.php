<?php
/**
 * Image generator service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

use PressWOW\SocialImage\Options\Settings_Repository;
use WP_Error;

/**
 * GD-based social image generator.
 *
 * Composites layers (featured image, text, shapes, images) onto a canvas.
 */
class Image_Generator {

	use Color_Trait;

	/**
	 * Output image width.
	 */
	private const IMAGE_WIDTH = 1200;

	/**
	 * Output image height.
	 */
	private const IMAGE_HEIGHT = 630;

	/**
	 * Per-post suppression counters during explicit regeneration meta writes.
	 *
	 * @var array<int, int>
	 */
	private static array $suppressed_posts = array();

	/**
	 * Re-entrancy guard for active image generation per post ID.
	 *
	 * @var array<int, bool>
	 */
	private static array $generating_posts = array();

	/**
	 * Post IDs queued for coalesced automatic generation in this request.
	 *
	 * @var array<int, bool>
	 */
	private array $pending_auto_generate_posts = array();

	/**
	 * Constructor.
	 *
	 * @param Text_Renderer       $text_renderer    Text rendering service.
	 * @param Shape_Renderer      $shape_renderer   Shape rendering service.
	 * @param Hash_Service        $hash_service     Hash computation service.
	 * @param Template_Service    $template_service Template CRUD and resolution service.
	 * @param Settings_Repository $settings         Settings repository.
	 */
	public function __construct(
		private Text_Renderer $text_renderer,
		private Shape_Renderer $shape_renderer,
		private Hash_Service $hash_service,
		private Template_Service $template_service,
		private Settings_Repository $settings
	) {}

	/**
	 * Check whether automatic generation is currently suppressed for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_auto_generation_suppressed( int $post_id ): bool {
		return ( self::$suppressed_posts[ $post_id ] ?? 0 ) > 0;
	}

	/**
	 * Suppress automatic generation hooks for a post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function suppress_auto_generation( int $post_id ): void {
		self::$suppressed_posts[ $post_id ] = ( self::$suppressed_posts[ $post_id ] ?? 0 ) + 1;
	}

	/**
	 * Release one level of automatic generation suppression for a post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function release_auto_generation( int $post_id ): void {
		if ( ! isset( self::$suppressed_posts[ $post_id ] ) ) {
			return;
		}

		--self::$suppressed_posts[ $post_id ];
		if ( self::$suppressed_posts[ $post_id ] <= 0 ) {
			unset( self::$suppressed_posts[ $post_id ] );
		}
	}

	/**
	 * Maybe generate social image on post save.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Post object.
	 * @return void
	 */
	public function maybe_generate_on_save( mixed $post_id, mixed $post ): void {
		if ( ! is_numeric( $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}

		$id = (int) $post_id;
		unset( $this->pending_auto_generate_posts[ $id ] );

		$this->maybe_generate_for_post( $id, $post );
	}

	/**
	 * Coalesce generation when a featured image is assigned or changed.
	 *
	 * Some editor flows persist `_thumbnail_id` alongside other meta keys in the
	 * same request. Queuing per post ID until shutdown ensures duplicate meta
	 * updates run generation at most once.
	 *
	 * @param mixed $meta_id    Meta ID.
	 * @param mixed $post_id    Post ID.
	 * @param mixed $meta_key   Meta key.
	 * @param mixed $meta_value Meta value.
	 * @return void
	 */
	public function maybe_generate_on_thumbnail_change( mixed $meta_id, mixed $post_id, mixed $meta_key, mixed $meta_value ): void {
		unset( $meta_id, $meta_value );

		if ( '_thumbnail_id' !== $meta_key || ! is_numeric( $post_id ) ) {
			return;
		}

		$id = (int) $post_id;
		if ( $id <= 0 || self::is_auto_generation_suppressed( $id ) ) {
			return;
		}

		$this->queue_auto_generation( $id );
	}

	/**
	 * Coalesce generation when social image override meta changes.
	 *
	 * Bulk Edit updates these fields via direct post-meta writes, so they bypass
	 * the normal post-save hook that already triggers regeneration.
	 *
	 * @param mixed $meta_id    Meta ID or meta IDs for deleted hooks.
	 * @param mixed $post_id    Post ID.
	 * @param mixed $meta_key   Meta key.
	 * @param mixed $meta_value Meta value.
	 * @return void
	 */
	public function maybe_generate_on_social_image_meta_change( mixed $meta_id, mixed $post_id, mixed $meta_key, mixed $meta_value ): void {
		unset( $meta_id, $meta_value );

		if ( ! is_string( $meta_key ) || ! in_array( $meta_key, array( '_pwsocimg_headline', '_pwsocimg_template_id' ), true ) || ! is_numeric( $post_id ) ) {
			return;
		}

		$id = (int) $post_id;
		if ( $id <= 0 || self::is_auto_generation_suppressed( $id ) ) {
			return;
		}

		$this->queue_auto_generation( $id );
	}

	/**
	 * Flush coalesced automatic generation requests once per post ID.
	 *
	 * @return void
	 */
	public function flush_pending_auto_generations(): void {
		if ( array() === $this->pending_auto_generate_posts ) {
			return;
		}

		$post_ids                          = array_keys( $this->pending_auto_generate_posts );
		$this->pending_auto_generate_posts = array();

		foreach ( $post_ids as $post_id ) {
			$this->maybe_generate_for_post_id( $post_id );
		}
	}

	/**
	 * Evaluate and trigger automatic generation for a post ID when eligible.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function maybe_generate_for_post_id( int $post_id ): void {
		if ( $post_id <= 0 || self::is_auto_generation_suppressed( $post_id ) ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$this->maybe_generate_for_post( $post_id, $post );
	}

	/**
	 * Queue a post ID for coalesced automatic generation on shutdown.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function queue_auto_generation( int $post_id ): void {
		$this->pending_auto_generate_posts[ $post_id ] = true;
		if ( false === has_action( 'shutdown', array( $this, 'flush_pending_auto_generations' ) ) ) {
			add_action( 'shutdown', array( $this, 'flush_pending_auto_generations' ) );
		}
	}

	/**
	 * Generate a social image when the current post state requires it.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	private function maybe_generate_for_post( int $post_id, \WP_Post $post ): void {
		if ( self::is_auto_generation_suppressed( $post_id ) || isset( self::$generating_posts[ $post_id ] ) ) {
			return;
		}

		// Skip autosaves and revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			return;
		}

		// Skip template CPT itself.
		if ( 'pwsocimg_template' === $post->post_type ) {
			return;
		}

		// Check if automatic generation is enabled for this post type.
		if ( ! $this->settings->is_auto_generate_enabled( $post->post_type ) ) {
			return;
		}

		// Get template ID (checks per-post override, then post-type default).
		$template_id = $this->template_service->get_template_for_post( $post_id, $post->post_type );
		if ( ! $template_id ) {
			return;
		}

		// Check if regeneration needed.
		if ( ! $this->needs_regeneration( $post_id, $template_id ) ) {
			return;
		}

		$this->generate( $post_id, $template_id );
	}

	/**
	 * Generate social image for a post.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $template_id Template post ID.
	 * @return int|false Attachment ID of generated image, or false on failure.
	 */
	public function generate( int $post_id, int $template_id ): int|false {
		if ( isset( self::$generating_posts[ $post_id ] ) ) {
			return false;
		}

		self::$generating_posts[ $post_id ] = true;

		try {
			// Get template data.
			$template = $this->template_service->get_template( $template_id );
			if ( ! $template ) {
				return false;
			}
			$config = $template['config'];

			// Create blank canvas with background color.
			$bg_color = is_string( $config['backgroundColor'] ?? null ) ? $config['backgroundColor'] : '#000000';
			$image    = $this->create_blank_canvas( $bg_color );
			if ( ! $image ) {
				return false;
			}

			// Render all layers in z-order (index 0 = bottom).
			imagealphablending( $image, true );
			$layers = is_array( $config['layers'] ?? null ) ? $config['layers'] : array();

			foreach ( $layers as $layer ) {
				if ( ! is_array( $layer ) || empty( $layer['visible'] ) ) {
					continue;
				}

				match ( $layer['type'] ?? '' ) {
					'featured_image' => $this->render_featured_image_layer( $image, $layer, $post_id ),
					'text'           => $this->render_text_layer( $image, $layer, $post_id ),
					'image'          => $this->render_image_layer( $image, $layer ),
					'shape'          => $this->shape_renderer->render( $image, $layer ),
					default          => null,
				};
			}

			// Remember previous attachment so we can delete it only after updating meta.
			$previous_id = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );

			// Save image.
			$saved = $this->save_image( $image, $post_id, $previous_id );
			unset( $image );

			if ( false === $saved ) {
				return false;
			}

			$attachment_id = $saved['attachment_id'];
			$file_path     = $saved['file_path'];

			// Update post meta BEFORE removing the previous attachment so the post never points at a deleted ID.
			update_post_meta( $post_id, '_pwsocimg_generated_id', $attachment_id );

			$headline = (string) get_post_meta( $post_id, '_pwsocimg_headline', true );
			$hash     = $this->hash_service->compute( $post_id, $template_id, $headline );
			update_post_meta( $post_id, '_pwsocimg_hash', $hash );

			if ( $previous_id > 0 && $previous_id !== $attachment_id ) {
				$this->delete_previous_attachment( $previous_id, $file_path );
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

	/**
	 * Force regenerate the social image for a post and return result metadata.
	 *
	 * @param int         $post_id     Post ID.
	 * @param int|null    $template_id Optional template override to save before generating.
	 * @param string|null $headline    Optional headline override to save before generating.
	 * @return array{success: bool, post_id: int, template_id: int, attachment_id: int, image_url: string}|WP_Error
	 */
	public function regenerate_for_post( int $post_id, ?int $template_id = null, ?string $headline = null ): array|WP_Error {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'presswow-socialimage' ), array( 'status' => 404 ) );
		}

		if ( ! $this->settings->is_post_type_active( $post->post_type ) ) {
			return new WP_Error(
				'post_type_inactive',
				__( 'Social images are disabled for this post type.', 'presswow-socialimage' ),
				array( 'status' => 400 )
			);
		}

		if ( ! has_post_thumbnail( $post_id ) ) {
			return new WP_Error( 'no_thumbnail', __( 'Post has no featured image.', 'presswow-socialimage' ), array( 'status' => 400 ) );
		}

		unset( $this->pending_auto_generate_posts[ $post_id ] );
		self::suppress_auto_generation( $post_id );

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
			self::release_auto_generation( $post_id );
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

	/**
	 * Check if regeneration is needed.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $template_id Template post ID.
	 * @return bool True if image needs regeneration.
	 */
	public function needs_regeneration( int $post_id, int $template_id ): bool {
		$stored_hash = (string) get_post_meta( $post_id, '_pwsocimg_hash', true );
		if ( empty( $stored_hash ) ) {
			return true;
		}

		$headline     = (string) get_post_meta( $post_id, '_pwsocimg_headline', true );
		$current_hash = $this->hash_service->compute( $post_id, $template_id, $headline );

		return $stored_hash !== $current_hash;
	}

	/**
	 * Create a blank canvas filled with a background color.
	 *
	 * @param string $hex_color Hex color string (e.g. '#000000').
	 * @return \GdImage|false GD image resource, or false on failure.
	 */
	private function create_blank_canvas( string $hex_color ): \GdImage|false {
		$output = imagecreatetruecolor( self::IMAGE_WIDTH, self::IMAGE_HEIGHT );
		if ( false === $output ) {
			return false;
		}

		$color = $this->allocate_color( $output, $hex_color );
		imagefill( $output, 0, 0, $color );

		return $output;
	}

	/**
	 * Render the post's featured image as a layer.
	 *
	 * @param \GdImage            $image   GD image canvas.
	 * @param array<string, mixed> $layer  Featured image layer config.
	 * @param int                 $post_id Post ID to get featured image from.
	 * @return void
	 */
	private function render_featured_image_layer( \GdImage $image, array $layer, int $post_id ): void {
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		$source   = $this->load_attachment_image( $thumb_id );
		if ( ! $source ) {
			return;
		}

		$src_width  = imagesx( $source );
		$src_height = imagesy( $source );
		$dst_x      = (int) ( $layer['x'] ?? 0 );
		$dst_y      = (int) ( $layer['y'] ?? 0 );
		$dst_width  = (int) ( $layer['width'] ?? self::IMAGE_WIDTH );
		$dst_height = (int) ( $layer['height'] ?? self::IMAGE_HEIGHT );
		$fit        = is_string( $layer['fit'] ?? null ) ? $layer['fit'] : 'cover';

		if ( $dst_width <= 0 || $dst_height <= 0 ) {
			unset( $source );
			return;
		}

		imagealphablending( $image, true );

		match ( $fit ) {
			'contain' => $this->composite_contain( $image, $source, $src_width, $src_height, $dst_x, $dst_y, $dst_width, $dst_height ),
			'stretch' => imagecopyresampled( $image, $source, $dst_x, $dst_y, 0, 0, $dst_width, $dst_height, $src_width, $src_height ),
			default   => $this->composite_cover( $image, $source, $src_width, $src_height, $dst_x, $dst_y, $dst_width, $dst_height ),
		};

		unset( $source );
	}

	/**
	 * Composite source image with "cover" mode (center-crop to fill).
	 *
	 * @param \GdImage $dst        Destination image.
	 * @param \GdImage $src        Source image.
	 * @param int      $src_width  Source width.
	 * @param int      $src_height Source height.
	 * @param int      $dst_x      Destination X.
	 * @param int      $dst_y      Destination Y.
	 * @param int      $dst_width  Destination width.
	 * @param int      $dst_height Destination height.
	 * @return void
	 */
	private function composite_cover(
		\GdImage $dst,
		\GdImage $src,
		int $src_width,
		int $src_height,
		int $dst_x,
		int $dst_y,
		int $dst_width,
		int $dst_height
	): void {
		if ( $src_width <= 0 || $src_height <= 0 || $dst_width <= 0 || $dst_height <= 0 ) {
			return;
		}

		$src_ratio    = $src_width / $src_height;
		$target_ratio = $dst_width / $dst_height;

		if ( $src_ratio > $target_ratio ) {
			$crop_height = $src_height;
			$crop_width  = max( 1, (int) ( $src_height * $target_ratio ) );
			$crop_x      = (int) ( ( $src_width - $crop_width ) / 2 );
			$crop_y      = 0;
		} else {
			$crop_width  = $src_width;
			$crop_height = max( 1, (int) ( $src_width / $target_ratio ) );
			$crop_x      = 0;
			$crop_y      = (int) ( ( $src_height - $crop_height ) / 2 );
		}

		imagecopyresampled( $dst, $src, $dst_x, $dst_y, $crop_x, $crop_y, $dst_width, $dst_height, $crop_width, $crop_height );
	}

	/**
	 * Composite source image with "contain" mode (fit inside, centered).
	 *
	 * @param \GdImage $dst        Destination image.
	 * @param \GdImage $src        Source image.
	 * @param int      $src_width  Source width.
	 * @param int      $src_height Source height.
	 * @param int      $dst_x      Destination X.
	 * @param int      $dst_y      Destination Y.
	 * @param int      $dst_width  Destination width.
	 * @param int      $dst_height Destination height.
	 * @return void
	 */
	private function composite_contain(
		\GdImage $dst,
		\GdImage $src,
		int $src_width,
		int $src_height,
		int $dst_x,
		int $dst_y,
		int $dst_width,
		int $dst_height
	): void {
		if ( $src_width <= 0 || $src_height <= 0 || $dst_width <= 0 || $dst_height <= 0 ) {
			return;
		}

		$src_ratio    = $src_width / $src_height;
		$target_ratio = $dst_width / $dst_height;

		if ( $src_ratio > $target_ratio ) {
			$render_width  = $dst_width;
			$render_height = max( 1, (int) ( $dst_width / $src_ratio ) );
		} else {
			$render_height = $dst_height;
			$render_width  = max( 1, (int) ( $dst_height * $src_ratio ) );
		}

		$render_x = $dst_x + (int) ( ( $dst_width - $render_width ) / 2 );
		$render_y = $dst_y + (int) ( ( $dst_height - $render_height ) / 2 );

		imagecopyresampled( $dst, $src, $render_x, $render_y, 0, 0, $render_width, $render_height, $src_width, $src_height );
	}

	/**
	 * Render a text layer onto the image.
	 *
	 * @param \GdImage            $image   GD image.
	 * @param array<string, mixed> $layer  Text layer configuration.
	 * @param int                 $post_id Post ID for placeholder resolution.
	 * @return void
	 */
	private function render_text_layer( \GdImage $image, array $layer, int $post_id ): void {
		$text_type = is_string( $layer['textType'] ?? null ) ? $layer['textType'] : 'title';
		$text      = $this->resolve_placeholder( $text_type, $post_id );

		$this->text_renderer->render( $image, $layer, $text );
	}

	/**
	 * Render an image layer onto the image.
	 *
	 * @param \GdImage            $image GD image.
	 * @param array<string, mixed> $layer Image layer configuration.
	 * @return void
	 */
	private function render_image_layer( \GdImage $image, array $layer ): void {
		$image_id = (int) ( $layer['imageId'] ?? 0 );
		$source   = $this->load_attachment_image( $image_id );
		if ( ! $source ) {
			return;
		}

		$src_width  = imagesx( $source );
		$src_height = imagesy( $source );
		$dst_x      = (int) ( $layer['x'] ?? 0 );
		$dst_y      = (int) ( $layer['y'] ?? 0 );
		$dst_width  = (int) ( $layer['width'] ?? $src_width );
		$dst_height = (int) ( $layer['height'] ?? $src_height );

		if ( $dst_width <= 0 || $dst_height <= 0 ) {
			unset( $source );
			return;
		}

		// Resample and composite with alpha.
		imagealphablending( $image, true );
		imagecopyresampled( $image, $source, $dst_x, $dst_y, 0, 0, $dst_width, $dst_height, $src_width, $src_height );
		unset( $source );
	}

	/**
	 * Resolve a placeholder type to actual text from the post.
	 *
	 * @param string $type    Placeholder type.
	 * @param int    $post_id Post ID.
	 * @return string Resolved text.
	 */
	private function resolve_placeholder( string $type, int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}

		$raw = match ( $type ) {
			'image_headline' => $this->get_image_headline_text( $post_id ),
			'title'          => get_the_title( $post_id ),
			'date'           => (string) get_the_date( '', $post_id ),
			'author'         => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'categories'     => implode( ', ', $this->get_post_category_names( $post_id ) ),
			'tags'           => implode( ', ', $this->get_post_tag_names( $post_id ) ),
			default          => '',
		};

		if ( '' === $raw ) {
			return '';
		}

		return html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Resolve the custom image headline or fall back to the post title.
	 *
	 * @param int $post_id Post ID.
	 * @return string Headline text.
	 */
	private function get_image_headline_text( int $post_id ): string {
		$headline = trim( (string) get_post_meta( $post_id, '_pwsocimg_headline', true ) );

		return '' !== $headline ? $headline : get_the_title( $post_id );
	}

	/**
	 * Get category names for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string> Category names.
	 */
	private function get_post_category_names( int $post_id ): array {
		$terms = get_the_terms( $post_id, 'category' );
		if ( ! is_array( $terms ) ) {
			return array();
		}

		return array_values(
			array_map(
				static fn( \WP_Term $term ): string => $term->name,
				$terms
			)
		);
	}

	/**
	 * Get tag names for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string> Tag names.
	 */
	private function get_post_tag_names( int $post_id ): array {
		$terms = get_the_terms( $post_id, 'post_tag' );
		if ( ! is_array( $terms ) ) {
			return array();
		}

		return array_values(
			array_map(
				static fn( \WP_Term $term ): string => $term->name,
				$terms
			)
		);
	}

	/**
	 * Save the generated image as a WordPress attachment.
	 *
	 * @param \GdImage $image       GD image resource.
	 * @param int      $post_id     Post ID this image belongs to.
	 * @param int      $previous_id Previous generated attachment ID, if any.
	 * @return array{attachment_id: int, file_path: string}|false Attachment ID and path, or false on failure.
	 */
	private function save_image( \GdImage $image, int $post_id, int $previous_id ): array|false {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
			return false;
		}

		$save_dir = $upload_dir['basedir'] . '/pwsocimg';

		if ( ! is_dir( $save_dir ) && ! wp_mkdir_p( $save_dir ) ) {
			return false;
		}

		$token     = bin2hex( random_bytes( 8 ) );
		$filename  = wp_unique_filename( $save_dir, sprintf( 'social-image-%d-%s.jpg', $post_id, $token ) );
		$file_path = $save_dir . '/' . $filename;

		// Save JPEG.
		$quality = $this->settings->jpeg_quality();
		$saved   = imagejpeg( $image, $file_path, $quality );

		if ( ! $saved ) {
			return false;
		}

		// Create WordPress attachment.
		// Load admin image functions early — plugins like Polylang Pro hook into
		// add_attachment and may call wp_generate_attachment_metadata() during insert.
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$file_type = wp_check_filetype( $filename, null );
		$mime_type = is_string( $file_type['type'] ?? null ) && '' !== $file_type['type']
		? $file_type['type']
		: 'image/jpeg';

		$attachment = array(
			'post_mime_type' => $mime_type,
			'post_title'     => sprintf(
				/* translators: %s: Post title */
				__( 'Social Image: %s', 'presswow-socialimage' ),
				get_the_title( $post_id )
			),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		// Suppress add_attachment hooks during insert. Plugins like Polylang Pro
		// duplicate every new attachment across languages, creating hundreds of
		// orphaned copies. Generated social images are internal and must not be
		// duplicated or synchronized.
		$attachment_id = $this->with_hooks_suppressed(
			'add_attachment',
			fn() => wp_insert_attachment( $attachment, $file_path, $post_id, true )
		);

		if ( is_wp_error( $attachment_id ) || ! is_int( $attachment_id ) || $attachment_id <= 0 ) {
			$previous_file = $previous_id > 0 ? get_attached_file( $previous_id ) : false;
			$same_path     = is_string( $previous_file ) && '' !== $previous_file
			&& $this->normalize_comparable_path( $previous_file ) === $this->normalize_comparable_path( $file_path );

			if ( ! $same_path && file_exists( $file_path ) ) {
				wp_delete_file( $file_path );
			}

			return false;
		}

		// Mark as plugin-generated so it's hidden from the media library.
		update_post_meta( $attachment_id, '_pwsocimg_generated', '1' );

		// Generate attachment metadata without WordPress image sub-sizes.
		$metadata = $this->generate_attachment_metadata( $attachment_id, $file_path );
		wp_update_attachment_metadata( $attachment_id, $metadata );

		return array(
			'attachment_id' => $attachment_id,
			'file_path'     => $file_path,
		);
	}

	/**
	 * Delete the previous generated attachment while preserving any shared file path.
	 *
	 * @param int    $previous_id         Previous attachment ID.
	 * @param string $preserved_file_path Newly created file path that must not be unlinked.
	 * @return void
	 */
	private function delete_previous_attachment( int $previous_id, string $preserved_file_path ): void {
		$preserved_normalized = $this->normalize_comparable_path( $preserved_file_path );
		$guard_file_deletion  = function ( mixed $file ) use ( $preserved_normalized ): mixed {
			if ( is_string( $file ) && '' !== $file && $this->normalize_comparable_path( $file ) === $preserved_normalized ) {
				return '';
			}

			return $file;
		};

		add_filter( 'wp_delete_file', $guard_file_deletion, PHP_INT_MAX );

		try {
			$this->with_hooks_suppressed(
				'delete_attachment',
				static fn() => wp_delete_attachment( $previous_id, true )
			);
		} finally {
			remove_filter( 'wp_delete_file', $guard_file_deletion, PHP_INT_MAX );
		}
	}

	/**
	 * Normalize a file path for collision comparisons before deletion.
	 *
	 * @param string $path File path.
	 * @return string Normalized realpath when resolvable, otherwise normalized path.
	 */
	private function normalize_comparable_path( string $path ): string {
		$resolved = realpath( $path );

		return wp_normalize_path( false !== $resolved ? $resolved : $path );
	}

	/**
	 * Execute a callback with all hooks for a given tag temporarily removed.
	 *
	 * Saves the current hook callbacks, removes them, executes the callback,
	 * then restores the original hooks. Prevents plugins like Polylang Pro
	 * from duplicating internal attachments.
	 *
	 * @param string   $hook_name WordPress hook name to suppress.
	 * @param callable $callback  Callback to execute while hooks are suppressed.
	 * @return mixed Return value from the callback.
	 */
	private function with_hooks_suppressed( string $hook_name, callable $callback ): mixed {
		global $wp_filter;
		$saved = isset( $wp_filter[ $hook_name ] ) && is_object( $wp_filter[ $hook_name ] ) ? clone $wp_filter[ $hook_name ] : null;
		remove_all_actions( $hook_name );

		try {
			return $callback();
		} finally {
			if ( null !== $saved ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores temporarily suppressed hook callbacks after media generation.
				$wp_filter[ $hook_name ] = $saved;
			}
		}
	}

	/**
	 * Generate attachment metadata while suppressing intermediate image sizes.
	 *
	 * Social images are already final-delivery assets, so keeping only the
	 * original file avoids unnecessary resized copies in uploads/pwsocimg.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file_path     Absolute file path.
	 * @return array<string, mixed> Attachment metadata.
	 */
	private function generate_attachment_metadata( int $attachment_id, string $file_path ): array {
		$disable_subsizes = static function ( mixed $new_sizes, mixed $image_meta, mixed $filtered_attachment_id ) use ( $attachment_id ): mixed {
			unset( $image_meta );

			if ( ! is_numeric( $filtered_attachment_id ) || (int) $filtered_attachment_id !== $attachment_id ) {
				return $new_sizes;
			}

			return array();
		};
		$preserve_jpeg    = static function ( mixed $output_format, mixed $filename, mixed $mime_type ) use ( $file_path ): mixed {
			if ( ! is_array( $output_format ) || ! is_string( $filename ) || ! is_string( $mime_type ) ) {
				return $output_format;
			}

			if ( 'image/jpeg' !== $mime_type || wp_normalize_path( $filename ) !== wp_normalize_path( $file_path ) ) {
				return $output_format;
			}

			$output_format['image/jpeg'] = 'image/jpeg';

			return $output_format;
		};

		add_filter( 'intermediate_image_sizes_advanced', $disable_subsizes, 10, 3 );
		add_filter( 'image_editor_output_format', $preserve_jpeg, PHP_INT_MAX, 3 );

		try {
			return wp_generate_attachment_metadata( $attachment_id, $file_path );
		} finally {
			remove_filter( 'intermediate_image_sizes_advanced', $disable_subsizes, 10 );
			remove_filter( 'image_editor_output_format', $preserve_jpeg, PHP_INT_MAX );
		}
	}

	/**
	 * Load a GD image from a WordPress attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return \GdImage|false GD image resource, or false when unavailable.
	 */
	private function load_attachment_image( int $attachment_id ): \GdImage|false {
		if ( ! $attachment_id ) {
			return false;
		}

		$file_path = get_attached_file( $attachment_id );
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return false;
		}

		return $this->load_image_from_file( $file_path );
	}

	/**
	 * Load a GD image from a file path.
	 *
	 * Resolves the format via MIME type first, falling back to file extension
	 * when wp_check_filetype() returns an empty MIME.
	 *
	 * @param string $file_path Absolute file path.
	 * @return \GdImage|false GD image resource, or false on failure.
	 */
	private function load_image_from_file( string $file_path ): \GdImage|false {
		$mime = wp_check_filetype( $file_path )['type'];
		$mime = is_string( $mime ) ? $mime : '';

		// Normalize MIME to a simple format key; fall back to file extension.
		$format = match ( $mime ) {
			'image/jpeg' => 'jpeg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
			default      => strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) ),
		};

		return match ( $format ) {
			'jpg', 'jpeg' => imagecreatefromjpeg( $file_path ),
			'png'         => imagecreatefrompng( $file_path ),
			'gif'         => imagecreatefromgif( $file_path ),
			'webp'        => function_exists( 'imagecreatefromwebp' ) ? imagecreatefromwebp( $file_path ) : false,
			'avif'        => function_exists( 'imagecreatefromavif' ) ? imagecreatefromavif( $file_path ) : false,
			default       => false,
		};
	}
}
