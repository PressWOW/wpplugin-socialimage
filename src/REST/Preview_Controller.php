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
 * REST API endpoints for preview generation and manual regeneration.
 */
class Preview_Controller extends WP_REST_Controller {

	use REST_Controller_Trait;

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'pwsocimg/v1';

	/**
	 * Constructor.
	 *
	 * @param Image_Generator $image_generator Image generator service.
	 */
	public function __construct(
		private Image_Generator $image_generator
	) {}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Force regenerate for a specific post.
		register_rest_route(
			$this->namespace,
			'/regenerate/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'regenerate' ),
				'permission_callback' => static fn( WP_REST_Request $request ): bool => current_user_can( 'edit_post', (int) $request['post_id'] ),
				'args'                => array(
					'post_id'     => array(
						'type'              => 'integer',
						'minimum'           => 1,
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					),
					'template_id' => array(
						'type'              => 'integer',
						'minimum'           => 0,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					),
					'headline'    => array(
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Get social image info for a post.
		register_rest_route(
			$this->namespace,
			'/image-info/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_image_info' ),
				'permission_callback' => static fn( WP_REST_Request $request ): bool => current_user_can( 'edit_post', (int) $request['post_id'] ),
				'args'                => array(
					'post_id' => array(
						'type'              => 'integer',
						'minimum'           => 1,
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Force regenerate a social image.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function regenerate( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$post_id         = (int) $request['post_id'];
		$req_template_id = $request->get_param( 'template_id' );
		$req_headline    = $request->get_param( 'headline' );

		try {
			$result = $this->image_generator->regenerate_for_post(
				$post_id,
				null !== $req_template_id ? absint( $req_template_id ) : null,
				is_string( $req_headline ) ? $req_headline : null
			);
		} catch ( \Throwable $e ) {
			return $this->handle_exception( $e, 'regenerate_failed' );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success'       => true,
				'attachment_id' => $result['attachment_id'],
				'image_url'     => $result['image_url'],
			)
		);
	}

	/**
	 * Get social image info for a post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_image_info( WP_REST_Request $request ): WP_REST_Response {
		$post_id      = (int) $request['post_id'];
		$generated_id = (int) get_post_meta( $post_id, '_pwsocimg_generated_id', true );
		$image_url    = $generated_id ? wp_get_attachment_url( $generated_id ) : '';

		return new WP_REST_Response(
			array(
				'post_id'       => $post_id,
				'attachment_id' => $generated_id,
				'image_url'     => false !== $image_url ? $image_url : '',
				'has_image'     => ! empty( $image_url ),
			)
		);
	}
}
