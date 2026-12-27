<?php
/**
 * WordPress Abilities API registration for PressWOW Social Image.
 *
 * @package PressWOW\SocialImage\Abilities
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Abilities;

use PressWOW\SocialImage\Services\Image_Generator;
use PressWOW\SocialImage\Services\Template_Service;
use WP_Error;

/**
 * Registers PressWOW Social Image abilities using the WordPress 7.2 Abilities API.
 */
final class Abilities_Registrar {

	/**
	 * Constructor.
	 *
	 * @param Template_Service $template_service Template CRUD service.
	 * @param Image_Generator  $image_generator  Image generator service.
	 */
	public function __construct(
		private readonly Template_Service $template_service,
		private readonly Image_Generator $image_generator,
	) {}

	/**
	 * Register the PressWOW Social Image ability category.
	 *
	 * @return void
	 */
	public static function register_categories(): void {
		wp_register_ability_category(
			'presswow-socialimage',
			array(
				'label'       => __( 'PressWOW Social Image', 'presswow-socialimage' ),
				'description' => __( 'List social image templates and regenerate generated social images for posts.', 'presswow-socialimage' ),
			)
		);
	}

	/**
	 * Register PressWOW Social Image abilities.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		wp_register_ability(
			'presswow-socialimage/list-templates',
			array(
				'label'                 => __( 'List Social Image Templates', 'presswow-socialimage' ),
				'description'           => __( 'Returns configured social image templates, optionally filtered by post type.', 'presswow-socialimage' ),
				'category'              => 'presswow-socialimage',
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_type' => array(
							'type'        => 'string',
							'default'     => '',
							'description' => __( 'Optional post type slug filter.', 'presswow-socialimage' ),
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'properties'           => array(
						'templates' => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'properties'           => array(
									'id'          => array( 'type' => 'integer' ),
									'title'       => array( 'type' => 'string' ),
									'status'      => array( 'type' => 'string' ),
									'post_types'  => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'layer_count' => array( 'type' => 'integer' ),
								),
								'additionalProperties' => false,
							),
						),
					),
					'additionalProperties' => false,
				),
				'execute_callback'      => array( $this, 'execute_list_templates' ),
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);

		wp_register_ability(
			'presswow-socialimage/regenerate-image',
			array(
				'label'                 => __( 'Regenerate Post Social Image', 'presswow-socialimage' ),
				'description'           => __( 'Generates a fresh social image attachment for a post.', 'presswow-socialimage' ),
				'category'              => 'presswow-socialimage',
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'Target post ID.', 'presswow-socialimage' ),
						),
						'template_id' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => __( 'Optional template override.', 'presswow-socialimage' ),
						),
						'headline'    => array(
							'type'        => 'string',
							'description' => __( 'Optional headline override.', 'presswow-socialimage' ),
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'properties'           => array(
						'success'       => array( 'type' => 'boolean' ),
						'post_id'       => array( 'type' => 'integer' ),
						'template_id'   => array( 'type' => 'integer' ),
						'attachment_id' => array( 'type' => 'integer' ),
						'image_url'     => array( 'type' => 'string' ),
					),
					'additionalProperties' => false,
				),
				'execute_callback'      => array( $this, 'execute_regenerate_image' ),
				'permission_callback'   => array( $this, 'check_regenerate_permission' ),
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Execute callback for `presswow-socialimage/list-templates`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array{templates: list<array{id: int, title: string, status: string, post_types: list<string>, layer_count: int}>}
	 */
	public function execute_list_templates( mixed $input = array() ): array {
		$input_data = is_array( $input ) ? $input : array();
		$raw_type   = is_string( $input_data['post_type'] ?? null ) ? $input_data['post_type'] : '';
		$post_type  = sanitize_key( $raw_type );

		$templates = '' !== $post_type
		? $this->template_service->get_templates_for_post_type( $post_type )
		: $this->template_service->get_templates();

		$result = array();
		foreach ( $templates as $template ) {
			$layers     = $template['config']['layers'] ?? array();
			$post_types = array_values( array_filter( $template['post_types'], 'is_string' ) );
			$result[]   = array(
				'id'          => (int) $template['id'],
				'title'       => (string) $template['title'],
				'status'      => (string) $template['status'],
				'post_types'  => $post_types,
				'layer_count' => is_array( $layers ) ? count( $layers ) : 0,
			);
		}

		return array( 'templates' => $result );
	}

	/**
	 * Check per-post editing capability for `presswow-socialimage/regenerate-image`.
	 *
	 * @param mixed $input Validated input array or null during discovery.
	 * @return bool
	 */
	public function check_regenerate_permission( mixed $input = null ): bool {
		if ( is_array( $input ) && isset( $input['post_id'] ) ) {
			return current_user_can( 'edit_post', absint( $input['post_id'] ) );
		}

		return current_user_can( 'edit_posts' );
	}

	/**
	 * Execute callback for `presswow-socialimage/regenerate-image`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array{success: bool, post_id: int, template_id: int, attachment_id: int, image_url: string}|WP_Error
	 */
	public function execute_regenerate_image( mixed $input ): array|WP_Error {
		$input_data  = is_array( $input ) ? $input : array();
		$post_id     = absint( $input_data['post_id'] ?? 0 );
		$template_id = array_key_exists( 'template_id', $input_data ) ? absint( $input_data['template_id'] ) : null;
		$headline    = array_key_exists( 'headline', $input_data ) && is_string( $input_data['headline'] )
		? $input_data['headline']
		: null;

		return $this->image_generator->regenerate_for_post( $post_id, $template_id, $headline );
	}
}
