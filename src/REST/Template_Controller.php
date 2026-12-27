<?php
/**
 * Template REST controller.
 *
 * @package PressWOW\SocialImage\REST
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\REST;

use PressWOW\SocialImage\Admin\Settings_Page;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Template_Service;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST API endpoints for template CRUD, fonts, and post types.
 */
class Template_Controller extends WP_REST_Controller {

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
	 * @param Template_Service $template_service Template service.
	 * @param Font_Resolver    $font_resolver    Font resolver service.
	 */
	public function __construct(
		private Template_Service $template_service,
		private Font_Resolver $font_resolver
	) {}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Templates CRUD.
		register_rest_route(
			$this->namespace,
			'/templates',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_templates' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
					'args'                => array(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_template' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
					'args'                => array(
						'title'      => array(
							'type'              => 'string',
							'default'           => '',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'config'     => array(
							'type'              => 'object',
							'default'           => array(),
							'validate_callback' => 'rest_validate_request_arg',
						),
						'post_types' => array(
							'type'              => 'array',
							'default'           => array(),
							'validate_callback' => 'rest_validate_request_arg',
							'items'             => array(
								'type' => 'string',
							),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/templates/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_template' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
					'args'                => array(
						'id' => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => 'PUT, PATCH',
					'callback'            => array( $this, 'update_template' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
					'args'                => array(
						'id'         => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'absint',
						),
						'title'      => array(
							'type'              => 'string',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'config'     => array(
							'type'              => 'object',
							'validate_callback' => 'rest_validate_request_arg',
						),
						'post_types' => array(
							'type'              => 'array',
							'validate_callback' => 'rest_validate_request_arg',
							'items'             => array(
								'type' => 'string',
							),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_template' ),
					'permission_callback' => fn() => current_user_can( 'manage_options' ),
					'args'                => array(
						'id' => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// Templates for a specific post type (used by sidebar dropdown).
		register_rest_route(
			$this->namespace,
			'/templates/post-type/(?P<post_type>[a-z0-9_-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_templates_for_post_type' ),
				'permission_callback' => fn() => current_user_can( 'edit_posts' ),
				'args'                => array(
					'post_type' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		// Available fonts.
		register_rest_route(
			$this->namespace,
			'/fonts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_fonts' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
				'args'                => array(),
			)
		);

		// Available post types.
		register_rest_route(
			$this->namespace,
			'/post-types',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_post_types' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
				'args'                => array(),
			)
		);
	}

	/**
	 * Get all templates.
	 *
	 * @return WP_REST_Response
	 */
	public function get_templates(): WP_REST_Response {
		return new WP_REST_Response( $this->template_service->get_templates() );
	}

	/**
	 * Get a single template.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function get_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$template = $this->template_service->get_template( (int) $request['id'] );

		if ( ! $template ) {
			return $this->error( 'not_found', __( 'Template not found.', 'presswow-socialimage' ), 404 );
		}

		return new WP_REST_Response( $template );
	}

	/**
	 * Create a template.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function create_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$raw_title  = $request->get_param( 'title' );
		$raw_config = $request->get_param( 'config' );
		$raw_types  = $request->get_param( 'post_types' );

		$name       = is_string( $raw_title ) ? sanitize_text_field( $raw_title ) : '';
		$config     = is_array( $raw_config ) ? $raw_config : array();
		$post_types = is_array( $raw_types ) ? $raw_types : array();

		if ( '' === $name ) {
			return $this->error( 'missing_title', __( 'Template name is required.', 'presswow-socialimage' ) );
		}

		$template_id = $this->template_service->create_template( $name, $config, $post_types );

		if ( ! $template_id ) {
			return $this->error( 'create_failed', __( 'Failed to create template.', 'presswow-socialimage' ), 500 );
		}

		$template = $this->template_service->get_template( $template_id );
		return new WP_REST_Response( $template, 201 );
	}

	/**
	 * Update a template.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function update_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$template_id = (int) $request['id'];
		$data        = array_filter(
			array(
				'title'      => $request->get_param( 'title' ),
				'config'     => $request->get_param( 'config' ),
				'post_types' => $request->get_param( 'post_types' ),
			),
			fn( mixed $value ) => null !== $value
		);

		$success = $this->template_service->update_template( $template_id, $data );

		if ( ! $success ) {
			return $this->error( 'update_failed', __( 'Failed to update template.', 'presswow-socialimage' ), 500 );
		}

		$template = $this->template_service->get_template( $template_id );
		return new WP_REST_Response( $template );
	}

	/**
	 * Delete a template.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function delete_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$success = $this->template_service->delete_template( (int) $request['id'] );

		if ( ! $success ) {
			return $this->error( 'delete_failed', __( 'Failed to delete template.', 'presswow-socialimage' ), 500 );
		}

		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * Get templates for a specific post type.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_templates_for_post_type( WP_REST_Request $request ): WP_REST_Response {
		$raw_type  = $request['post_type'];
		$post_type = is_string( $raw_type ) ? sanitize_key( $raw_type ) : '';
		$templates = '' !== $post_type
		? $this->template_service->get_published_templates_for_post_type( $post_type )
		: array();

		return new WP_REST_Response( $templates );
	}

	/**
	 * Get available fonts.
	 *
	 * @return WP_REST_Response
	 */
	public function get_fonts(): WP_REST_Response {
		return new WP_REST_Response( $this->font_resolver->get_available_fonts() );
	}

	/**
	 * Get available public post types.
	 *
	 * @return WP_REST_Response
	 */
	public function get_post_types(): WP_REST_Response {
		$result = array();

		foreach ( Settings_Page::get_public_post_types() as $pt ) {
			$result[] = array(
				'name'  => $pt->name,
				'label' => $pt->label,
			);
		}

		return new WP_REST_Response( $result );
	}
}
