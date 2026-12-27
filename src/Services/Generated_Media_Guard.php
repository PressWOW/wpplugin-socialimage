<?php
/**
 * Guard for plugin-generated attachments and read-only REST metadata.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

/**
 * Excludes generated social-image attachments from admin/REST media queries
 * and strips read-only generated attachment ID writes from REST post saves.
 */
final class Generated_Media_Guard {

	/**
	 * Register administrator media-library isolation hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_filter( 'ajax_query_attachments_args', array( $this, 'hide_generated_media' ) );
		add_action( 'pre_get_posts', array( $this, 'hide_generated_media_list' ) );
	}

	/**
	 * Register REST attachment isolation and read-only meta stripping hooks.
	 *
	 * @return void
	 */
	public function register_rest_hooks(): void {
		add_filter( 'rest_attachment_query', array( $this, 'hide_generated_media_rest' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'strip_readonly_generated_meta' ), 10, 3 );
	}

	/**
	 * Filter generated attachments from the media modal.
	 *
	 * @param mixed $query Media query arguments.
	 * @return mixed
	 */
	public function hide_generated_media( mixed $query ): mixed {
		if ( ! is_array( $query ) ) {
			return $query;
		}

		$query['meta_query'] = $this->append_exclude_clause( $query['meta_query'] ?? null );

		return $query;
	}

	/**
	 * Filter generated attachments from the admin media list table.
	 *
	 * @param mixed $query Current query instance.
	 * @return void
	 */
	public function hide_generated_media_list( mixed $query ): void {
		if ( ! $query instanceof \WP_Query || ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}

		$query->set( 'meta_query', $this->append_exclude_clause( $query->get( 'meta_query' ) ) );
	}

	/**
	 * Filter generated attachments from REST attachment queries.
	 *
	 * @param mixed $args    Query arguments.
	 * @param mixed $request REST request.
	 * @return mixed
	 */
	public function hide_generated_media_rest( mixed $args, mixed $request ): mixed {
		unset( $request );

		if ( ! is_array( $args ) ) {
			return $args;
		}

		$args['meta_query'] = $this->append_exclude_clause( $args['meta_query'] ?? null );

		return $args;
	}

	/**
	 * Ignore client writes to read-only generated attachment metadata on post saves.
	 *
	 * Gutenberg submits the full merged entity `meta` object on post saves, which
	 * can include a stale `_pwsocimg_generated_id` value after backend regeneration.
	 * Stripping it before REST callbacks run preserves backend-only ownership while
	 * keeping the field readable via REST.
	 *
	 * @param mixed $response Current REST response or error.
	 * @param mixed $handler  Matched route handler.
	 * @param mixed $request  REST request.
	 * @return mixed
	 */
	public function strip_readonly_generated_meta( mixed $response, mixed $handler, mixed $request ): mixed {
		if ( ! is_array( $handler ) || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		if ( ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) ) {
			return $response;
		}

		$callback = $handler['callback'] ?? null;
		if ( ! is_array( $callback ) || ! ( ( $callback[0] ?? null ) instanceof \WP_REST_Posts_Controller ) ) {
			return $response;
		}

		$meta = $request->get_param( 'meta' );
		if ( is_array( $meta ) && array_key_exists( '_pwsocimg_generated_id', $meta ) ) {
			unset( $meta['_pwsocimg_generated_id'] );
			$request->set_param( 'meta', $meta );
		}

		return $response;
	}

	/**
	 * Wrap any existing meta query with an AND exclusion clause for generated attachments.
	 *
	 * Preserves top-level `OR` or nested clauses intact instead of appending onto a
	 * top-level `OR` array or overwriting top-level keys.
	 *
	 * @param mixed $meta_query Existing meta query clauses.
	 * @return array<int|string, mixed>
	 */
	private function append_exclude_clause( mixed $meta_query ): array {
		$exclude_clause = array(
			'key'     => '_pwsocimg_generated',
			'compare' => 'NOT EXISTS',
		);

		if ( ! is_array( $meta_query ) || array() === $meta_query ) {
			return array( $exclude_clause );
		}

		return array(
			'relation' => 'AND',
			$meta_query,
			$exclude_clause,
		);
	}
}
