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

	protected $namespace = 'pwsocimg/v1';

	public function __construct(
		private Template_Service $template_service,
		private Font_Resolver $font_resolver
	) {}

	public function register_routes(): void {
		$admin_cap = static fn(): bool => current_user_can( 'manage_options' );
		$id_arg    = array( 'id' => $this->id_arg() );
		$fields    = fn( bool $with_defaults ): array => array(
			'title'      => $this->arg( 'string', array( 'sanitize_callback' => 'sanitize_text_field' ) + ( $with_defaults ? array( 'default' => '' ) : array() ) ),
			'config'     => $this->arg( 'object', $with_defaults ? array( 'default' => array() ) : array() ),
			'post_types' => $this->arg( 'array', array( 'items' => array( 'type' => 'string' ) ) + ( $with_defaults ? array( 'default' => array() ) : array() ) ),
		);

		register_rest_route(
			$this->namespace,
			'/templates',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_templates' ),
					'permission_callback' => $admin_cap,
					'args'                => array(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_template' ),
					'permission_callback' => $admin_cap,
					'args'                => $fields( true ),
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
					'permission_callback' => $admin_cap,
					'args'                => $id_arg,
				),
				array(
					'methods'             => 'PUT, PATCH',
					'callback'            => array( $this, 'update_template' ),
					'permission_callback' => $admin_cap,
					'args'                => $id_arg + $fields( false ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_template' ),
					'permission_callback' => $admin_cap,
					'args'                => $id_arg,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/templates/post-type/(?P<post_type>[a-z0-9_-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_templates_for_post_type' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'args'                => array(
					'post_type' => $this->arg(
						'string',
						array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						)
					),
				),
			)
		);

		foreach (
			array(
				'/fonts'      => 'get_fonts',
				'/post-types' => 'get_post_types',
			) as $route => $callback
		) {
			register_rest_route(
				$this->namespace,
				$route,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, $callback ),
					'permission_callback' => $admin_cap,
					'args'                => array(),
				)
			);
		}
	}

	public function get_templates(): WP_REST_Response {
		return new WP_REST_Response( $this->template_service->get_templates() );
	}

	public function get_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$template = $this->template_service->get_template( (int) $request['id'] );

		return $template
		? new WP_REST_Response( $template )
		: $this->error( 'not_found', __( 'Template not found.', 'presswow-socialimage' ), 404 );
	}

	public function create_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$raw_title = $request->get_param( 'title' );
		$name      = is_string( $raw_title ) ? sanitize_text_field( $raw_title ) : '';
		if ( '' === $name ) {
			return $this->error( 'missing_title', __( 'Template name is required.', 'presswow-socialimage' ) );
		}

		$raw_config  = $request->get_param( 'config' );
		$raw_types   = $request->get_param( 'post_types' );
		$template_id = $this->template_service->create_template(
			$name,
			is_array( $raw_config ) ? $raw_config : array(),
			is_array( $raw_types ) ? $raw_types : array()
		);

		return $template_id > 0
		? new WP_REST_Response( $this->template_service->get_template( $template_id ), 201 )
		: $this->error( 'create_failed', __( 'Failed to create template.', 'presswow-socialimage' ), 500 );
	}

	public function update_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$template_id = (int) $request['id'];
		$data        = array_filter(
			array(
				'title'      => $request->get_param( 'title' ),
				'config'     => $request->get_param( 'config' ),
				'post_types' => $request->get_param( 'post_types' ),
			),
			static fn( mixed $value ): bool => null !== $value
		);

		return $this->template_service->update_template( $template_id, $data )
		? new WP_REST_Response( $this->template_service->get_template( $template_id ) )
		: $this->error( 'update_failed', __( 'Failed to update template.', 'presswow-socialimage' ), 500 );
	}

	public function delete_template( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		return $this->template_service->delete_template( (int) $request['id'] )
		? new WP_REST_Response( array( 'deleted' => true ) )
		: $this->error( 'delete_failed', __( 'Failed to delete template.', 'presswow-socialimage' ), 500 );
	}

	public function get_templates_for_post_type( WP_REST_Request $request ): WP_REST_Response {
		$post_type = is_string( $request['post_type'] ) ? sanitize_key( $request['post_type'] ) : '';

		return new WP_REST_Response(
			'' !== $post_type ? $this->template_service->get_published_templates_for_post_type( $post_type ) : array()
		);
	}

	public function get_fonts(): WP_REST_Response {
		return new WP_REST_Response( $this->font_resolver->get_available_fonts() );
	}

	public function get_post_types(): WP_REST_Response {
		return new WP_REST_Response( Settings_Page::get_public_post_type_options() );
	}
}
