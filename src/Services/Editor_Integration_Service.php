<?php
/**
 * Shared editor integration service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

use PressWOW\SocialImage\PostTypes\Template_Post_Type;

/**
 * Helpers shared between the Gutenberg sidebar panel and the Bulk Edit integration.
 *
 * Depends on Template_Service for all template lookups so there is no
 * duplicated query logic in consumer classes.
 */
class Editor_Integration_Service {

	/**
	 * Shared mutation counter incremented whenever templates change.
	 *
	 * @var int
	 */
	private static int $template_version = 0;

	/**
	 * Per-instance cache: post-type slug -> published template list.
	 *
	 * @var array<string, array<int, array{id: int, title: string}>>
	 */
	private array $templates_cache = array();

	/**
	 * Mutation version captured when this instance populated its cache.
	 *
	 * @var int
	 */
	private int $cache_version = -1;

	/**
	 * Constructor.
	 *
	 * @param Template_Service $template_service Template service.
	 */
	public function __construct(
		private Template_Service $template_service
	) {}

	/**
	 * Register template mutation hooks to invalidate cached editor lists.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		self::ensure_invalidation_hooks();
	}

	/**
	 * Clear this instance's cached template lists.
	 *
	 * @return void
	 */
	public function invalidate_cache(): void {
		$this->templates_cache = array();
		$this->cache_version   = -1;
	}

	/**
	 * Increment the shared mutation counter when a template post changes.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public static function handle_template_mutation( mixed $post_id ): void {
		if ( ! is_numeric( $post_id ) ) {
			return;
		}

		$post = get_post( (int) $post_id );
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE === $post->post_type ) {
			++self::$template_version;
		}
	}

	/**
	 * Increment the shared mutation counter when template post-type assignments change.
	 *
	 * @param mixed $meta_id   Metadata ID.
	 * @param mixed $object_id Post ID.
	 * @param mixed $meta_key  Metadata key.
	 * @return void
	 */
	public static function handle_template_meta_mutation( mixed $meta_id, mixed $object_id, mixed $meta_key ): void {
		unset( $meta_id, $object_id );

		if ( '_pwsocimg_post_types' === $meta_key ) {
			++self::$template_version;
		}
	}

	/**
	 * Ensure template mutation hooks are active in the current hook registry.
	 *
	 * Checks `has_action()` so long-lived test runners that reset `$wp_filter`
	 * reattach invalidation hooks cleanly.
	 *
	 * @return void
	 */
	private static function ensure_invalidation_hooks(): void {
		if ( false === has_action( 'save_post_' . Template_Post_Type::POST_TYPE, array( self::class, 'handle_template_mutation' ) ) ) {
			add_action( 'save_post_' . Template_Post_Type::POST_TYPE, array( self::class, 'handle_template_mutation' ) );
		}
		if ( false === has_action( 'delete_post', array( self::class, 'handle_template_mutation' ) ) ) {
			add_action( 'delete_post', array( self::class, 'handle_template_mutation' ) );
		}
		if ( false === has_action( 'trashed_post', array( self::class, 'handle_template_mutation' ) ) ) {
			add_action( 'trashed_post', array( self::class, 'handle_template_mutation' ) );
		}
		if ( false === has_action( 'untrashed_post', array( self::class, 'handle_template_mutation' ) ) ) {
			add_action( 'untrashed_post', array( self::class, 'handle_template_mutation' ) );
		}
		if ( false === has_action( 'added_post_meta', array( self::class, 'handle_template_meta_mutation' ) ) ) {
			add_action( 'added_post_meta', array( self::class, 'handle_template_meta_mutation' ), 10, 3 );
		}
		if ( false === has_action( 'updated_post_meta', array( self::class, 'handle_template_meta_mutation' ) ) ) {
			add_action( 'updated_post_meta', array( self::class, 'handle_template_meta_mutation' ), 10, 3 );
		}
		if ( false === has_action( 'deleted_post_meta', array( self::class, 'handle_template_meta_mutation' ) ) ) {
			add_action( 'deleted_post_meta', array( self::class, 'handle_template_meta_mutation' ), 10, 3 );
		}
	}

	/**
	 * Return the plugin-relative path to the AI prompt template for the
	 * image-headline field. Used by both the Bulk Edit field definition and
	 * the Gutenberg sidebar to request AI generation via presswow-bulkedit.
	 *
	 * @return string Path relative to WP_CONTENT_DIR with a leading slash (no file extension).
	 */
	public function get_headline_ai_template_path(): string {
		return '/plugins/presswow-socialimage/prompt-templates/field-image-headline';
	}

	/**
	 * Return published templates for a post type, using the per-instance cache.
	 *
	 * @param string $post_type Post type slug.
	 * @return array<int, array{id: int, title: string}>
	 */
	private function get_cached_templates( string $post_type ): array {
		self::ensure_invalidation_hooks();

		if ( $this->cache_version !== self::$template_version ) {
			$this->templates_cache = array();
			$this->cache_version   = self::$template_version;
		}

		if ( ! isset( $this->templates_cache[ $post_type ] ) ) {
			$raw                                 = $this->template_service->get_published_templates_for_post_type( $post_type );
			$this->templates_cache[ $post_type ] = array_map(
				static fn( array $template ): array => array(
					'id'    => (int) $template['id'],
					'title' => (string) $template['title'],
				),
				$raw
			);
		}

		return $this->templates_cache[ $post_type ];
	}

	/**
	 * Return template options suitable for a <select> / radio list in both
	 * the Bulk Edit UI and the Gutenberg sidebar.
	 *
	 * The first entry is always the canonical "use post-type default" option
	 * (value 0, label "Use default").
	 *
	 * @param string $post_type Post type slug.
	 * @return array<int, array{id: int, title: string}> Ordered list of options.
	 */
	public function get_bulk_template_options( string $post_type ): array {
		$options = array(
			array(
				'id'    => 0,
				'title' => __( 'Use default', 'presswow-socialimage' ),
			),
		);

		$templates = $this->get_cached_templates( $post_type );

		foreach ( $templates as $template ) {
			$options[] = array(
				'id'    => (int) $template['id'],
				'title' => (string) $template['title'],
			);
		}

		return $options;
	}

	/**
	 * Check whether a given template ID is valid for a post type.
	 *
	 * Returns true for ID 0 (the "use default" sentinel) and for any
	 * template that is assigned to the requested post type.
	 *
	 * @param int    $template_id Template post ID (0 = use default).
	 * @param string $post_type   Post type slug.
	 * @return bool
	 */
	public function is_allowed_bulk_template( int $template_id, string $post_type ): bool {
		if ( 0 === $template_id ) {
			return true;
		}

		$templates = $this->get_cached_templates( $post_type );

		foreach ( $templates as $template ) {
			if ( (int) $template['id'] === $template_id ) {
				return true;
			}
		}

		return false;
	}
}
