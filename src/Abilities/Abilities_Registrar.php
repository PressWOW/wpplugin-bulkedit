<?php
/**
 * WordPress Abilities API registration for PressWOW Bulk Edit.
 *
 * @package PressWOW\BulkEdit\Abilities
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Abilities;

use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Post_Updater;
use WP_Error;

final class Abilities_Registrar {

	public function __construct(
		private readonly Field_Registry $field_registry,
		private readonly Post_Updater $updater,
	) {}

	public static function register_categories(): void {
		wp_register_ability_category(
			'presswow-bulkedit',
			array(
				'label'       => __( 'PressWOW Bulk Edit', 'presswow-bulkedit' ),
				'description' => __( 'Discover and update bulk-editable post fields, taxonomies, and metadata.', 'presswow-bulkedit' ),
			)
		);
	}

	public function register_abilities(): void {
		$meta = static fn( bool $is_readonly ): array => array(
			'annotations'  => array(
				'readonly'    => $is_readonly,
				'destructive' => false,
				'idempotent'  => true,
			),
			'public'       => true,
			'show_in_rest' => true,
		);
		$t    = static fn( string $type ): array => array( 'type' => $type );

		wp_register_ability(
			'presswow-bulkedit/list-fields',
			array(
				'label'                 => __( 'List Bulk-Editable Fields', 'presswow-bulkedit' ),
				'description'           => __( 'Returns available bulk-editable fields for a WordPress post type.', 'presswow-bulkedit' ),
				'category'              => 'presswow-bulkedit',
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_type' => array(
							'type'        => 'string',
							'default'     => 'post',
							'description' => __( 'Target post type slug.', 'presswow-bulkedit' ),
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_type' => $t( 'string' ),
						'fields'    => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'name'       => $t( 'string' ),
									'key'        => $t( 'string' ),
									'type'       => $t( 'string' ),
									'field_type' => $t( 'string' ),
									'default'    => $t( 'boolean' ),
								),
							),
						),
					),
					'additionalProperties' => false,
				),
				'execute_callback'      => array( $this, 'execute_list_fields' ),
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => $meta( true ),
			)
		);

		wp_register_ability(
			'presswow-bulkedit/update-field',
			array(
				'label'                 => __( 'Update Bulk-Editable Field', 'presswow-bulkedit' ),
				'description'           => __( 'Updates a single post field, taxonomy term set, or meta value.', 'presswow-bulkedit' ),
				'category'              => 'presswow-bulkedit',
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => Post_Updater::get_update_field_schema(),
					'required'             => array( 'post_id', 'field_key', 'field_type', 'value' ),
					'additionalProperties' => false,
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'    => $t( 'integer' ),
						'field_key'  => $t( 'string' ),
						'field_type' => $t( 'string' ),
						'updated'    => $t( 'boolean' ),
					),
					'additionalProperties' => false,
				),
				'execute_callback'      => array( $this, 'execute_update_field' ),
				'permission_callback'   => array( $this, 'check_update_field_permission' ),
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => $meta( false ),
			)
		);
	}

	/** @return array{post_type: string, fields: list<array<string, mixed>>}|WP_Error */
	public function execute_list_fields( mixed $input = array() ): array|WP_Error {
		$post_type = sanitize_key( is_array( $input ) && is_string( $input['post_type'] ?? null ) ? $input['post_type'] : 'post' );
		$post_type = '' !== $post_type ? $post_type : 'post';

		if ( ! Field_Registry::is_supported_post_type( $post_type ) ) {
			return new WP_Error( 'invalid_post_type', __( 'Invalid or unsupported post type.', 'presswow-bulkedit' ), array( 'status' => 400 ) );
		}

		$fields = array_map(
			static function ( array $field ): array {
				unset( $field['validate'] );
				return $field;
			},
			$this->field_registry->get_fields( $post_type )
		);

		return array(
			'post_type' => $post_type,
			'fields'    => array_values( $fields ),
		);
	}

	public function check_update_field_permission( mixed $input = null ): bool {
		if ( is_array( $input ) && isset( $input['post_id'] ) && is_scalar( $input['post_id'] ) ) {
			return current_user_can( 'edit_post', absint( $input['post_id'] ) );
		}
		return current_user_can( 'edit_posts' );
	}

	/** @return array{post_id: int, field_key: string, field_type: string, updated: bool}|WP_Error */
	public function execute_update_field( mixed $input = array() ): array|WP_Error {
		$input      = is_array( $input ) ? $input : array();
		$post_id    = is_scalar( $input['post_id'] ?? null ) ? absint( $input['post_id'] ) : 0;
		$field_key  = is_string( $input['field_key'] ?? null ) ? sanitize_text_field( $input['field_key'] ) : '';
		$field_type = is_string( $input['field_type'] ?? null ) ? sanitize_key( $input['field_type'] ) : '';
		$operation  = is_string( $input['operation'] ?? null ) ? sanitize_key( $input['operation'] ) : 'set';

		$result = $this->updater->update_registered_field( $this->field_registry, $post_id, $field_key, $field_type, $input['value'] ?? null, $operation );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'post_id'    => $post_id,
			'field_key'  => $field_key,
			'field_type' => $field_type,
			'updated'    => true,
		);
	}
}
