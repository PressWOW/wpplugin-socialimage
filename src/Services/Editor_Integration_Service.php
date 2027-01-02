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
 */
class Editor_Integration_Service {

	private static int $template_version = 0;

	/** @var array<string, array<int, array{id: int, title: string}>> */
	private array $templates_cache = array();

	private int $cache_version = -1;

	public function __construct(
		private Template_Service $template_service
	) {}

	public function register_hooks(): void {
		self::ensure_invalidation_hooks();
	}

	public function invalidate_cache(): void {
		$this->templates_cache = array();
		$this->cache_version   = -1;
	}

	public static function handle_template_mutation( mixed $post_id ): void {
		if ( ! is_numeric( $post_id ) ) {
			return;
		}

		$post = get_post( (int) $post_id );
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE === $post->post_type ) {
			++self::$template_version;
		}
	}

	public static function handle_template_meta_mutation( mixed $meta_id, mixed $object_id, mixed $meta_key ): void {
		unset( $meta_id, $object_id );

		if ( '_pwsocimg_post_types' === $meta_key ) {
			++self::$template_version;
		}
	}

	public function get_headline_ai_prompt_file(): string {
		return '/plugins/presswow-socialimage/prompt-templates/field-image-headline.md';
	}

	/** @return array<int, array{id: int, title: string}> */
	public function get_bulk_template_options( string $post_type ): array {
		return array_merge(
			array(
				array(
					'id'    => 0,
					'title' => __( 'Use default', 'presswow-socialimage' ),
				),
			),
			$this->get_cached_templates( $post_type )
		);
	}

	public function is_allowed_bulk_template( int $template_id, string $post_type ): bool {
		return 0 === $template_id
		|| array_any(
			$this->get_cached_templates( $post_type ),
			static fn( array $template ): bool => $template['id'] === $template_id
		);
	}

	/** @return array<int, array{id: int, title: string}> */
	private function get_cached_templates( string $post_type ): array {
		self::ensure_invalidation_hooks();

		if ( $this->cache_version !== self::$template_version ) {
			$this->templates_cache = array();
			$this->cache_version   = self::$template_version;
		}

		if ( ! isset( $this->templates_cache[ $post_type ] ) ) {
			$this->templates_cache[ $post_type ] = array_map(
				static fn( array $template ): array => array(
					'id'    => (int) $template['id'],
					'title' => (string) $template['title'],
				),
				$this->template_service->get_published_templates_for_post_type( $post_type )
			);
		}

		return $this->templates_cache[ $post_type ];
	}

	private static function ensure_invalidation_hooks(): void {
		$hooks = array(
			'save_post_' . Template_Post_Type::POST_TYPE => array( 'handle_template_mutation', 1 ),
			'delete_post'                                => array( 'handle_template_mutation', 1 ),
			'trashed_post'                               => array( 'handle_template_mutation', 1 ),
			'untrashed_post'                             => array( 'handle_template_mutation', 1 ),
			'added_post_meta'                            => array( 'handle_template_meta_mutation', 3 ),
			'updated_post_meta'                          => array( 'handle_template_meta_mutation', 3 ),
			'deleted_post_meta'                          => array( 'handle_template_meta_mutation', 3 ),
		);

		foreach ( $hooks as $hook => $spec ) {
			$callback = array( self::class, $spec[0] );
			if ( false === has_action( $hook, $callback ) ) {
				add_action( $hook, $callback, 10, $spec[1] );
			}
		}
	}
}
