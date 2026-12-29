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

	public function __construct(
		private readonly Template_Service $template_service,
		private readonly Image_Generator $image_generator,
	) {}

	public static function register_categories(): void {
		wp_register_ability_category(
			'presswow-socialimage',
			array(
				'label'       => __( 'PressWOW Social Image', 'presswow-socialimage' ),
				'description' => __( 'List social image templates and regenerate generated social images for posts.', 'presswow-socialimage' ),
			)
		);
	}

	public function register_abilities(): void {
		$obj  = static fn( array $properties, array $extra = array() ): array => array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		) + $extra;
		$meta = static fn( bool $is_readonly ): array => array(
			'annotations'  => array(
				'readonly'    => $is_readonly,
				'destructive' => false,
				'idempotent'  => true,
			),
			'public'       => true,
			'show_in_rest' => true,
		);

		wp_register_ability(
			'presswow-socialimage/list-templates',
			array(
				'label'                 => __( 'List Social Image Templates', 'presswow-socialimage' ),
				'description'           => __( 'Returns configured social image templates, optionally filtered by post type.', 'presswow-socialimage' ),
				'category'              => 'presswow-socialimage',
				'input_schema'          => $obj(
					array(
						'post_type' => array(
							'type'        => 'string',
							'default'     => '',
							'description' => __( 'Optional post type slug filter.', 'presswow-socialimage' ),
						),
					),
					array( 'default' => array() )
				),
				'output_schema'         => $obj(
					array(
						'templates' => array(
							'type'  => 'array',
							'items' => $obj(
								array(
									'id'          => array( 'type' => 'integer' ),
									'title'       => array( 'type' => 'string' ),
									'status'      => array( 'type' => 'string' ),
									'post_types'  => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'layer_count' => array( 'type' => 'integer' ),
								)
							),
						),
					)
				),
				'execute_callback'      => array( $this, 'execute_list_templates' ),
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => $meta( true ),
			)
		);

		wp_register_ability(
			'presswow-socialimage/regenerate-image',
			array(
				'label'                 => __( 'Regenerate Post Social Image', 'presswow-socialimage' ),
				'description'           => __( 'Generates a fresh social image attachment for a post.', 'presswow-socialimage' ),
				'category'              => 'presswow-socialimage',
				'input_schema'          => $obj(
					array(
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
					array( 'required' => array( 'post_id' ) )
				),
				'output_schema'         => $obj(
					array(
						'success'       => array( 'type' => 'boolean' ),
						'post_id'       => array( 'type' => 'integer' ),
						'template_id'   => array( 'type' => 'integer' ),
						'attachment_id' => array( 'type' => 'integer' ),
						'image_url'     => array( 'type' => 'string' ),
					)
				),
				'execute_callback'      => array( $this, 'execute_regenerate_image' ),
				'permission_callback'   => array( $this, 'check_regenerate_permission' ),
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => $meta( false ),
			)
		);
	}

	/** @return array{templates: list<array{id: int, title: string, status: string, post_types: list<string>, layer_count: int}>} */
	public function execute_list_templates( mixed $input = array() ): array {
		$input_data = is_array( $input ) ? $input : array();
		$post_type  = is_string( $input_data['post_type'] ?? null ) ? sanitize_key( $input_data['post_type'] ) : '';
		$templates  = '' !== $post_type
		? $this->template_service->get_templates_for_post_type( $post_type )
		: $this->template_service->get_templates();

		return array(
			'templates' => array_map(
				static fn( array $template ): array => array(
					'id'          => (int) $template['id'],
					'title'       => (string) $template['title'],
					'status'      => (string) $template['status'],
					'post_types'  => array_values( array_filter( $template['post_types'], 'is_string' ) ),
					'layer_count' => is_array( $template['config']['layers'] ?? null ) ? count( $template['config']['layers'] ) : 0,
				),
				$templates
			),
		);
	}

	public function check_regenerate_permission( mixed $input = null ): bool {
		return ( is_array( $input ) && isset( $input['post_id'] ) )
		? current_user_can( 'edit_post', absint( $input['post_id'] ) )
		: current_user_can( 'edit_posts' );
	}

	/** @return array{success: bool, post_id: int, template_id: int, attachment_id: int, image_url: string}|WP_Error */
	public function execute_regenerate_image( mixed $input ): array|WP_Error {
		$data = is_array( $input ) ? $input : array();

		return $this->image_generator->regenerate_for_post(
			absint( $data['post_id'] ?? 0 ),
			array_key_exists( 'template_id', $data ) ? absint( $data['template_id'] ) : null,
			array_key_exists( 'headline', $data ) && is_string( $data['headline'] ) ? $data['headline'] : null
		);
	}
}
