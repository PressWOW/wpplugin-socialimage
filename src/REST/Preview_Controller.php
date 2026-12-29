<?php
/**
 * Preview REST controller.
 *
 * @package PressWOW\SocialImage\REST
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\REST;

use PressWOW\SocialImage\Services\Image_Generator;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST API endpoints for per-post social image info and manual regeneration.
 */
class Preview_Controller extends WP_REST_Controller {

	use REST_Controller_Trait;

	protected $namespace = 'pwsocimg/v1';

	public function __construct(
		private Image_Generator $image_generator
	) {}

	public function register_routes(): void {
		$can_edit = static fn( WP_REST_Request $request ): bool => current_user_can( 'edit_post', (int) $request['post_id'] );

		register_rest_route(
			$this->namespace,
			'/regenerate/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'regenerate' ),
				'permission_callback' => $can_edit,
				'args'                => array(
					'post_id'     => $this->id_arg(),
					'template_id' => $this->arg(
						'integer',
						array(
							'minimum'           => 0,
							'sanitize_callback' => 'absint',
						)
					),
					'headline'    => $this->arg( 'string', array( 'sanitize_callback' => 'sanitize_text_field' ) ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/image-info/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_image_info' ),
				'permission_callback' => $can_edit,
				'args'                => array( 'post_id' => $this->id_arg() ),
			)
		);
	}

	public function regenerate( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$req_template_id = $request->get_param( 'template_id' );
		$req_headline    = $request->get_param( 'headline' );

		try {
			$result = $this->image_generator->regenerate_for_post(
				(int) $request['post_id'],
				null !== $req_template_id ? absint( $req_template_id ) : null,
				is_string( $req_headline ) ? $req_headline : null
			);
		} catch ( \Throwable $e ) {
			return $this->handle_exception( $e, 'regenerate_failed' );
		}

		return is_wp_error( $result )
		? $result
		: new WP_REST_Response(
			array(
				'success'       => true,
				'attachment_id' => $result['attachment_id'],
				'image_url'     => $result['image_url'],
			)
		);
	}

	public function get_image_info( WP_REST_Request $request ): WP_REST_Response {
		$post_id      = (int) $request['post_id'];
		$generated_id = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
		$image_url    = $generated_id > 0 ? wp_get_attachment_url( $generated_id ) : false;

		return new WP_REST_Response(
			array(
				'post_id'       => $post_id,
				'attachment_id' => $generated_id,
				'image_url'     => false !== $image_url ? $image_url : '',
				'has_image'     => false !== $image_url && '' !== $image_url,
			)
		);
	}
}
