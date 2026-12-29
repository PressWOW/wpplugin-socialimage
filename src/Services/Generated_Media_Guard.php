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

	public function register_admin_hooks(): void {
		add_filter( 'ajax_query_attachments_args', array( $this, 'hide_generated_media' ) );
		add_action( 'pre_get_posts', array( $this, 'hide_generated_media_list' ) );
	}

	public function register_rest_hooks(): void {
		add_filter( 'rest_attachment_query', array( $this, 'hide_generated_media' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'strip_readonly_generated_meta' ), 10, 3 );
	}

	/** Filter generated attachments from media modal and REST attachment queries. */
	public function hide_generated_media( mixed $query ): mixed {
		if ( ! is_array( $query ) ) {
			return $query;
		}

		$query['meta_query'] = $this->append_exclude_clause( $query['meta_query'] ?? null );

		return $query;
	}

	/** Filter generated attachments from the admin media list table. */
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

	/** Strip read-only `_pwsocimg_generated_id` from Gutenberg REST post saves. */
	public function strip_readonly_generated_meta( mixed $response, mixed $handler, mixed $request ): mixed {
		if (
			! is_array( $handler )
			|| ! $request instanceof \WP_REST_Request
			|| ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true )
		) {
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

	/** @return array<int|string, mixed> */
	private function append_exclude_clause( mixed $meta_query ): array {
		$exclude = array(
			'key'     => '_pwsocimg_generated',
			'compare' => 'NOT EXISTS',
		);

		return ( ! is_array( $meta_query ) || array() === $meta_query )
		? array( $exclude )
		: array(
			'relation' => 'AND',
			$meta_query,
			$exclude,
		);
	}
}
