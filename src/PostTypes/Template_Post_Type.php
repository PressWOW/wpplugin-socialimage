<?php
/**
 * Template custom post type.
 *
 * @package PressWOW\SocialImage\PostTypes
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\PostTypes;

/**
 * Register the social image template post type.
 */
class Template_Post_Type {

	/**
	 * Post type key.
	 */
	public const POST_TYPE = 'pwsocimg_template';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the template post type.
	 *
	 * @return void
	 */
	public function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Social Image Templates', 'presswow-socialimage' ),
					'singular_name'      => __( 'Social Image Template', 'presswow-socialimage' ),
					'add_new'            => __( 'Add New', 'presswow-socialimage' ),
					'add_new_item'       => __( 'Add New Template', 'presswow-socialimage' ),
					'edit_item'          => __( 'Edit Template', 'presswow-socialimage' ),
					'new_item'           => __( 'New Template', 'presswow-socialimage' ),
					'view_item'          => __( 'View Template', 'presswow-socialimage' ),
					'search_items'       => __( 'Search Templates', 'presswow-socialimage' ),
					'not_found'          => __( 'No templates found.', 'presswow-socialimage' ),
					'not_found_in_trash' => __( 'No templates found in Trash.', 'presswow-socialimage' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}
}
