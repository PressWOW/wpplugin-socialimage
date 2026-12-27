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
 * Registers post meta fields for the Gutenberg sidebar panel.
 */
class Sidebar_Panel {

	/**
	 * Constructor.
	 *
	 * @param Editor_Integration_Service $editor_integration Editor integration service.
	 * @param Settings_Repository        $settings           Settings repository.
	 */
	public function __construct(
		private Editor_Integration_Service $editor_integration,
		private Settings_Repository $settings = new Settings_Repository()
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_filter( 'pwbulk_register_fields', array( $this, 'register_bulk_fields' ), 10, 2 );
	}

	/**
	 * Register the image headline field for the PressWOW Bulk Edit plugin.
	 *
	 * @param mixed $fields    Existing field definitions.
	 * @param mixed $post_type The post type being edited.
	 * @return mixed Modified field definitions.
	 */
	public function register_bulk_fields( mixed $fields, mixed $post_type ): mixed {
		if ( ! is_array( $fields ) || ! is_string( $post_type ) || ! $this->settings->is_post_type_active( $post_type ) ) {
			return $fields;
		}

		$fields[] = array(
			'name'               => __( 'Social Image Headline', 'presswow-socialimage' ),
			'key'                => '_pwsocimg_headline',
			'type'               => 'text',
			'field_type'         => 'meta',
			'default'            => false,
			'exclude_post_types' => array( 'attachment' ),
			'ai'                 => true,
			'ai_template_path'   => $this->editor_integration->get_headline_ai_template_path(),
		);

		$template_options = array();
		foreach ( $this->editor_integration->get_bulk_template_options( $post_type ) as $option ) {
			$template_options[ (string) $option['id'] ] = $option['title'];
		}

		$fields[] = array(
			'name'               => __( 'Social Image Template', 'presswow-socialimage' ),
			'key'                => '_pwsocimg_template_id',
			'type'               => 'select',
			'field_type'         => 'meta',
			'default'            => false,
			'exclude_post_types' => array( 'attachment' ),
			'options'            => $template_options,
			'validate'           => function ( mixed $value, mixed $post_id ): true|\WP_Error {
				return $this->validate_bulk_template( $value, is_numeric( $post_id ) ? (int) $post_id : 0 );
			},
		);

		return $fields;
	}

	/**
	 * Validate that a submitted template ID is allowed for the post's post type.
	 *
	 * Accepts 0 (use post-type default) and any template assigned to the post type.
	 * Returns WP_Error for anything else — never silently coerces invalid IDs.
	 *
	 * @param mixed $value   The submitted value.
	 * @param int   $post_id The post being updated.
	 * @return true|\WP_Error
	 */
	private function validate_bulk_template( mixed $value, int $post_id ): true|\WP_Error {
		$post_type   = get_post_type( $post_id );
		$template_id = absint( $value );

		if ( false === $post_type ) {
			return new \WP_Error(
				'pwsocimg_invalid_post',
				__( 'Post not found.', 'presswow-socialimage' ),
				array( 'status' => 400 )
			);
		}

		if ( ! $this->editor_integration->is_allowed_bulk_template( $template_id, $post_type ) ) {
			return new \WP_Error(
				'pwsocimg_invalid_template',
				__( 'The selected template is not available for this post type.', 'presswow-socialimage' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Register post meta fields for REST API access.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		$auth_callback = static fn( mixed $allowed, mixed $meta_key, mixed $post_id ): bool => is_numeric( $post_id ) && current_user_can( 'edit_post', (int) $post_id );

		register_post_meta(
			'',
			'_pwsocimg_template_id',
			array(
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'integer',
				'default'       => 0,
				'auth_callback' => $auth_callback,
			)
		);

		register_post_meta(
			'',
			'_pwsocimg_headline',
			array(
				'show_in_rest'      => true,
				'single'            => true,
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => $auth_callback,
			)
		);

		register_post_meta(
			'',
			'_pwsocimg_generated_id',
			array(
				'show_in_rest'  => array(
					'schema' => array(
						'type'     => 'integer',
						'readonly' => true,
					),
				),
				'single'        => true,
				'type'          => 'integer',
				'default'       => 0,
				'auth_callback' => '__return_false',
			)
		);
	}
}
