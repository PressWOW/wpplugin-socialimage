<?php
/**
 * Gutenberg sidebar panel.
 *
 * @package PressWOW\SocialImage\Editor
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Editor;

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Editor_Integration_Service;

/**
 * Registers REST-visible post meta fields and optional PressWOW Bulk Edit field definitions.
 */
class Sidebar_Panel {

	public function __construct(
		private Editor_Integration_Service $editor_integration,
		private Settings_Repository $settings = new Settings_Repository()
	) {}

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_filter( 'pwbulk_register_fields', array( $this, 'register_bulk_fields' ), 10, 2 );
	}

	public function register_bulk_fields( mixed $fields, mixed $post_type ): mixed {
		if ( ! is_array( $fields ) || ! is_string( $post_type ) || ! $this->settings->is_post_type_active( $post_type ) ) {
			return $fields;
		}

		$template_options = array();
		foreach ( $this->editor_integration->get_bulk_template_options( $post_type ) as $option ) {
			$template_options[ (string) $option['id'] ] = $option['title'];
		}

		$base     = array(
			'field_type'         => 'meta',
			'default'            => false,
			'exclude_post_types' => array( 'attachment' ),
		);
		$fields[] = $base + array(
			'name'             => __( 'Social Image Headline', 'presswow-socialimage' ),
			'key'              => '_pwsocimg_headline',
			'type'             => 'text',
			'ai'               => true,
			'ai_template_path' => $this->editor_integration->get_headline_ai_template_path(),
		);
		$fields[] = $base + array(
			'name'     => __( 'Social Image Template', 'presswow-socialimage' ),
			'key'      => '_pwsocimg_template_id',
			'type'     => 'select',
			'options'  => $template_options,
			'validate' => fn( mixed $value, mixed $post_id ): true|\WP_Error => $this->validate_bulk_template( $value, is_numeric( $post_id ) ? (int) $post_id : 0 ),
		);

		return $fields;
	}

	public function register_meta(): void {
		$auth_callback = static fn( mixed $allowed, mixed $meta_key, mixed $post_id ): bool => is_numeric( $post_id ) && current_user_can( 'edit_post', (int) $post_id );

		$fields = array(
			'_pwsocimg_template_id'  => array(
				'show_in_rest'  => true,
				'type'          => 'integer',
				'default'       => 0,
				'auth_callback' => $auth_callback,
			),
			'_pwsocimg_headline'     => array(
				'show_in_rest'      => true,
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => $auth_callback,
			),
			'_pwsocimg_generated_id' => array(
				'show_in_rest'  => array(
					'schema' => array(
						'type'     => 'integer',
						'readonly' => true,
					),
				),
				'type'          => 'integer',
				'default'       => 0,
				'auth_callback' => '__return_false',
			),
		);

		foreach ( $fields as $meta_key => $args ) {
			register_post_meta( '', $meta_key, array( 'single' => true ) + $args );
		}
	}

	private function validate_bulk_template( mixed $value, int $post_id ): true|\WP_Error {
		$post_type = get_post_type( $post_id );
		if ( false === $post_type ) {
			return new \WP_Error( 'pwsocimg_invalid_post', __( 'Post not found.', 'presswow-socialimage' ), array( 'status' => 400 ) );
		}

		return $this->editor_integration->is_allowed_bulk_template( absint( $value ), $post_type )
		? true
		: new \WP_Error( 'pwsocimg_invalid_template', __( 'The selected template is not available for this post type.', 'presswow-socialimage' ), array( 'status' => 400 ) );
	}
}
