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

	/**
	 * Constructor.
	 *
	 * @param Settings_Repository $settings Settings repository.
	 */
	public function __construct(
		private Settings_Repository $settings
	) {}

	/**
	 * Get a single template with its configuration.
	 *
	 * @param int $template_id Template post ID.
	 * @return TemplateData|null Template data, or null if not found.
	 */
	public function get_template( int $template_id ): ?array {
		$post = get_post( $template_id );
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$config = get_post_meta( $template_id, '_pwsocimg_config', true );
		if ( is_string( $config ) ) {
			$config = json_decode( $config, true );
		}

		$post_types = get_post_meta( $template_id, '_pwsocimg_post_types', true );

		$config = is_array( $config ) ? $config : array(
			'backgroundColor' => '#000000',
			'layers'          => array(),
		);

		return array(
			'id'         => $template_id,
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'config'     => $config,
			'post_types' => is_array( $post_types ) ? $post_types : array(),
			'created'    => $post->post_date,
			'modified'   => $post->post_modified,
		);
	}

	/**
	 * Get all templates.
	 *
	 * @return array<int, TemplateData> Array of template data.
	 */
	public function get_templates(): array {
		$posts = get_posts(
			array(
				'post_type'              => Template_Post_Type::POST_TYPE,
				'numberposts'            => 100,
				'post_status'            => array( 'publish', 'draft' ),
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		$templates = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$template = $this->get_template( $post->ID );
			if ( $template ) {
				$templates[] = $template;
			}
		}

		return $templates;
	}

	/**
	 * Get templates assigned to a specific post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return array<int, TemplateData> Filtered templates.
	 */
	public function get_templates_for_post_type( string $post_type ): array {
		$all = $this->get_templates();

		return array_values(
			array_filter(
				$all,
				fn( array $template ) => in_array( $post_type, $template['post_types'], true )
			)
		);
	}

	/**
	 * Get published templates assigned to a specific post type.
	 *
	 * Mirrors the runtime behaviour in get_template_for_post(), which only
	 * honours a per-post override when the template is published.  Use this
	 * wherever the result drives UI options or validation so that draft
	 * templates never appear as selectable choices.
	 *
	 * @param string $post_type Post type slug.
	 * @return array<int, TemplateData> Published templates assigned to the post type.
	 */
	public function get_published_templates_for_post_type( string $post_type ): array {
		return array_values(
			array_filter(
				$this->get_templates_for_post_type( $post_type ),
				fn( array $template ) => 'publish' === $template['status']
			)
		);
	}

	/**
	 * Get the default template ID for a post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return int Template post ID, or 0.
	 */
	public function get_default_template_for_post_type( string $post_type ): int {
		$default = $this->settings->default_template( $post_type );
		if ( $default > 0 && $this->is_usable_template( $default, $post_type, false ) ) {
			return $default;
		}

		return 0;
	}

	/**
	 * Get the template ID for a specific post (per-post override or default).
	 *
	 * Validates that any per-post override belongs to the template post type,
	 * is published, and is assigned to the post's post type.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type slug.
	 * @return int Template post ID, or 0.
	 */
	public function get_template_for_post( int $post_id, string $post_type ): int {
		$override = (int) get_post_meta( $post_id, '_pwsocimg_template_id', true );
		if ( $override > 0 && $this->is_usable_template( $override, $post_type, true ) ) {
			return $override;
		}

		return $this->get_default_template_for_post_type( $post_type );
	}

	/**
	 * Validate template post type, publish status, and optional post-type assignment.
	 *
	 * @param int    $template_id        Template post ID.
	 * @param string $post_type          Target post type slug.
	 * @param bool   $require_assignment Whether `_pwsocimg_post_types` must contain `$post_type`.
	 * @return bool
	 */
	private function is_usable_template( int $template_id, string $post_type, bool $require_assignment ): bool {
		if ( $template_id <= 0 ) {
			return false;
		}

		$post = get_post( $template_id );
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}

		if ( ! $require_assignment ) {
			return true;
		}

		$assigned = get_post_meta( $template_id, '_pwsocimg_post_types', true );

		return is_array( $assigned ) && in_array( $post_type, $assigned, true );
	}

	/**
	 * Create a new template.
	 *
	 * @param string               $name       Template name.
	 * @param array<string, mixed> $config     Template configuration.
	 * @param array<int, string>   $post_types Assigned post type slugs.
	 * @return int Created template post ID.
	 */
	public function create_template( string $name, array $config = array(), array $post_types = array() ): int {
		$defaults = array(
			'backgroundColor' => '#000000',
			'layers'          => array(),
		);

		$config = wp_parse_args( $config, $defaults );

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

		$json = wp_json_encode( $config );
		if ( false !== $json ) {
			update_post_meta( $post_id, '_pwsocimg_config', wp_slash( $json ) );
		}
		update_post_meta( $post_id, '_pwsocimg_post_types', $this->sanitize_post_types( $post_types ) );

		return $post_id;
	}

	/**
	 * Update a template's configuration.
	 *
	 * @param int                  $template_id Template post ID.
	 * @param array<string, mixed> $data        Data to update (config, post_types, title).
	 * @return bool True on success.
	 */
	public function update_template( int $template_id, array $data ): bool {
		$post = get_post( $template_id );
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE !== $post->post_type ) {
			return false;
		}

		// Update title if provided.
		if ( isset( $data['title'] ) && is_string( $data['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $template_id,
					'post_title' => sanitize_text_field( $data['title'] ),
				)
			);
		}

		// Update config if provided.
		if ( isset( $data['config'] ) && is_array( $data['config'] ) ) {
			$json = wp_json_encode( $data['config'] );
			if ( false !== $json ) {
				update_post_meta( $template_id, '_pwsocimg_config', wp_slash( $json ) );
			}
		}

		// Update post types if provided.
		if ( isset( $data['post_types'] ) && is_array( $data['post_types'] ) ) {
			update_post_meta( $template_id, '_pwsocimg_post_types', $this->sanitize_post_types( $data['post_types'] ) );
		}

		return true;
	}

	/**
	 * Delete a template.
	 *
	 * @param int $template_id Template post ID.
	 * @return bool True on success.
	 */
	public function delete_template( int $template_id ): bool {
		$post = get_post( $template_id );
		if ( ! $post instanceof \WP_Post || Template_Post_Type::POST_TYPE !== $post->post_type ) {
			return false;
		}

		$result = wp_delete_post( $template_id, true );
		return $result instanceof \WP_Post;
	}

	/**
	 * Normalize an array of assigned post type slugs.
	 *
	 * @param array<int|string, mixed> $post_types Raw post type entries.
	 * @return array<int, string>
	 */
	private function sanitize_post_types( array $post_types ): array {
		$sanitized = array();
		foreach ( $post_types as $post_type ) {
			if ( ! is_scalar( $post_type ) ) {
				continue;
			}
			$slug = sanitize_key( (string) $post_type );
			if ( '' !== $slug ) {
				$sanitized[] = $slug;
			}
		}

		return array_values( array_unique( $sanitized ) );
	}
}
