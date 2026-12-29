<?php
/**
 * Template custom post type.
 *
 * @package PressWOW\SocialImage\PostTypes
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\PostTypes;

/**
 * Registers the private social image template post type.
 */
class Template_Post_Type {

	public const POST_TYPE = 'pwsocimg_template';

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Social Image Templates', 'presswow-socialimage' ),
					'singular_name' => __( 'Social Image Template', 'presswow-socialimage' ),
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
