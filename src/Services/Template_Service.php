<?php
/**
 * Template service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\PostTypes\Template_Post_Type;

/**
 * CRUD operations and template-to-post-type assignment logic.
 *
 * @phpstan-type TemplateConfig array{backgroundColor?: string, layers?: array<int, array<string, mixed>>}
 * @phpstan-type TemplateData array{id: int, title: string, status: string, config: TemplateConfig|array<string, mixed>, post_types: array<int, string>, created: string, modified: string}
 */
class Template_Service {

	private const DEFAULT_CONFIG = array(
		'backgroundColor' => '#000000',
		'layers'          => array(),
	);

	private ?string $last_config_json = null;

	/** @var array<string, mixed> */
	private array $last_config_decoded = self::DEFAULT_CONFIG;

	public function __construct(
		private Settings_Repository $settings
	) {}

	/** @return TemplateData|null */
	public function get_template( int $template_id ): ?array {
		$post = get_post( $template_id );

		return ( $post instanceof \WP_Post && Template_Post_Type::POST_TYPE === $post->post_type )
		? $this->hydrate_template( $post )
		: null;
	}

	/** @return array<int, TemplateData> */
	public function get_templates( bool $published_only = false ): array {
		$posts = get_posts(
			array(
				'post_type'              => Template_Post_Type::POST_TYPE,
				'numberposts'            => 100,
				'post_status'            => $published_only ? 'publish' : array( 'publish', 'draft' ),
				'orderby'                => array(
					'title' => 'ASC',
					'ID'    => 'ASC',
				),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		$templates = array();
		foreach ( $posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$templates[] = $this->hydrate_template( $post );
			}
		}

		return $templates;
	}

	/** @return array<int, TemplateData> */
	public function get_templates_for_post_type( string $post_type, bool $published_only = false ): array {
		return array_values(
			array_filter(
				$this->get_templates( $published_only ),
				static fn( array $template ): bool => in_array( $post_type, $template['post_types'], true )
			)
		);
	}

	/** @return array<int, TemplateData> */
	public function get_published_templates_for_post_type( string $post_type ): array {
		return $this->get_templates_for_post_type( $post_type, true );
	}

	public function get_default_template_for_post_type( string $post_type ): int {
		$default = $this->settings->default_template( $post_type );

		return ( $default > 0 && $this->is_usable_template( $default, $post_type, false ) ) ? $default : 0;
	}

	public function get_template_for_post( int $post_id, string $post_type ): int {
		$override = (int) get_post_meta( $post_id, '_pwsocimg_template_id', true );

		return ( $override > 0 && $this->is_usable_template( $override, $post_type, true ) )
		? $override
		: $this->get_default_template_for_post_type( $post_type );
	}

	/**
	 * @param array<string, mixed> $config     Template configuration.
	 * @param array<int, string>   $post_types Assigned post type slugs.
	 */
	public function create_template( string $name, array $config = array(), array $post_types = array() ): int {
		$post_id = wp_insert_post(
			array(
				'post_type'   => Template_Post_Type::POST_TYPE,
				'post_title'  => sanitize_text_field( $name ),
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return 0;
		}

		$this->write_meta( $post_id, wp_parse_args( $config, self::DEFAULT_CONFIG ), $post_types );

		return $post_id;
	}

	/** @param array<string, mixed> $data Data to update (title, config, post_types). */
	public function update_template( int $template_id, array $data ): bool {
		$post = get_post( $template_id );
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE !== $post->post_type ) {
			return false;
		}

		if ( isset( $data['title'] ) && is_string( $data['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $template_id,
					'post_title' => sanitize_text_field( $data['title'] ),
				)
			);
		}

		$this->write_meta(
			$template_id,
			is_array( $data['config'] ?? null ) ? $data['config'] : null,
			is_array( $data['post_types'] ?? null ) ? $data['post_types'] : null
		);

		return true;
	}

	public function delete_template( int $template_id ): bool {
		$post = get_post( $template_id );

		return $post instanceof \WP_Post
		&& Template_Post_Type::POST_TYPE === $post->post_type
		&& wp_delete_post( $template_id, true ) instanceof \WP_Post;
	}

	/** @return TemplateData */
	private function hydrate_template( \WP_Post $post ): array {
		$raw = get_post_meta( $post->ID, '_pwsocimg_config', true );
		if ( is_string( $raw ) ) {
			if ( $raw !== $this->last_config_json ) {
				$decoded                   = json_decode( $raw, true );
				$this->last_config_json    = $raw;
				$this->last_config_decoded = is_array( $decoded ) ? $decoded : self::DEFAULT_CONFIG;
			}
			$config = $this->last_config_decoded;
		} else {
			$config = is_array( $raw ) ? $raw : self::DEFAULT_CONFIG;
		}

		$post_types = get_post_meta( $post->ID, '_pwsocimg_post_types', true );

		return array(
			'id'         => $post->ID,
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'config'     => $config,
			'post_types' => is_array( $post_types ) ? $post_types : array(),
			'created'    => $post->post_date,
			'modified'   => $post->post_modified,
		);
	}

	private function is_usable_template( int $template_id, string $post_type, bool $require_assignment ): bool {
		$post = $template_id > 0 ? get_post( $template_id ) : null;
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}

		$assigned = $require_assignment ? get_post_meta( $template_id, '_pwsocimg_post_types', true ) : null;

		return ! $require_assignment || ( is_array( $assigned ) && in_array( $post_type, $assigned, true ) );
	}

	/**
	 * @param array<string, mixed>|null     $config     Template config to save.
	 * @param array<int|string, mixed>|null $post_types Assigned post types to save.
	 */
	private function write_meta( int $template_id, ?array $config, ?array $post_types ): void {
		if ( null !== $config ) {
			$json = wp_json_encode( $config );
			if ( false !== $json ) {
				update_post_meta( $template_id, '_pwsocimg_config', wp_slash( $json ) );
			}
		}

		if ( null !== $post_types ) {
			$sanitized = array_values(
				array_unique(
					array_filter(
						array_map(
							static fn( mixed $pt ): string => is_scalar( $pt ) ? sanitize_key( (string) $pt ) : '',
							$post_types
						)
					)
				)
			);
			update_post_meta( $template_id, '_pwsocimg_post_types', $sanitized );
		}
	}
}
