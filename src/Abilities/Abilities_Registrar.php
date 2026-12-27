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
use WP_Post;

/**
 * Registers PressWOW Bulk Edit abilities using the WordPress 7.2 Abilities API.
 */
final class Abilities_Registrar {

	/**
	 * Constructor.
	 *
	 * @param Field_Registry $field_registry Field registry service.
	 * @param Post_Updater   $updater        Post updater service.
	 */
	public function __construct(
		private readonly Field_Registry $field_registry,
		private readonly Post_Updater $updater,
	) {}

	/**
	 * Register WordPress Abilities hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Register the PressWOW Bulk Edit ability category.
	 *
	 * @return void
	 */
	public static function register_categories(): void {
		wp_register_ability_category(
			'presswow-bulkedit',
			array(
				'label'       => __( 'PressWOW Bulk Edit', 'presswow-bulkedit' ),
				'description' => __( 'Discover and update bulk-editable post fields, taxonomies, and metadata.', 'presswow-bulkedit' ),
			)
		);
	}

	/**
	 * Register PressWOW Bulk Edit abilities.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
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
						'post_type' => array( 'type' => 'string' ),
						'fields'    => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'name'       => array( 'type' => 'string' ),
									'key'        => array( 'type' => 'string' ),
									'type'       => array( 'type' => 'string' ),
									'field_type' => array( 'type' => 'string' ),
									'default'    => array( 'type' => 'boolean' ),
								),
							),
						),
					),
					'additionalProperties' => false,
				),
				'execute_callback'      => array( $this, 'execute_list_fields' ),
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
			'presswow-bulkedit/update-field',
			array(
				'label'                 => __( 'Update Bulk-Editable Field', 'presswow-bulkedit' ),
				'description'           => __( 'Updates a single post field, taxonomy term set, or meta value.', 'presswow-bulkedit' ),
				'category'              => 'presswow-bulkedit',
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'Target post ID.', 'presswow-bulkedit' ),
						),
						'field_key'  => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => __( 'Field key, taxonomy slug, or meta key.', 'presswow-bulkedit' ),
						),
						'field_type' => array(
							'type'        => 'string',
							'enum'        => array( 'post_field', 'taxonomy', 'meta' ),
							'description' => __( 'Field storage type.', 'presswow-bulkedit' ),
						),
						'value'      => array(
							'type'        => array( 'string', 'integer', 'number', 'boolean', 'array', 'null' ),
							'items'       => array(
								'type' => array( 'string', 'integer', 'number', 'boolean', 'null' ),
							),
							'description' => __( 'New field value.', 'presswow-bulkedit' ),
						),
						'operation'  => array(
							'type'        => 'string',
							'enum'        => array( 'set', 'add', 'remove' ),
							'default'     => 'set',
							'description' => __( 'Array meta update operation.', 'presswow-bulkedit' ),
						),
					),
					'required'             => array( 'post_id', 'field_key', 'field_type', 'value' ),
					'additionalProperties' => false,
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'    => array( 'type' => 'integer' ),
						'field_key'  => array( 'type' => 'string' ),
						'field_type' => array( 'type' => 'string' ),
						'updated'    => array( 'type' => 'boolean' ),
					),
					'additionalProperties' => false,
				),
				'execute_callback'      => array( $this, 'execute_update_field' ),
				'permission_callback'   => array( $this, 'check_update_field_permission' ),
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
	 * Execute callback for `presswow-bulkedit/list-fields`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array{post_type: string, fields: list<array<string, mixed>>}|WP_Error
	 */
	public function execute_list_fields( mixed $input = array() ): array|WP_Error {
		$input     = is_array( $input ) ? $input : array();
		$raw_type  = is_string( $input['post_type'] ?? null ) ? $input['post_type'] : 'post';
		$post_type = sanitize_key( $raw_type );

		if ( '' === $post_type ) {
			$post_type = 'post';
		}

		if ( ! Field_Registry::is_supported_post_type( $post_type ) ) {
			return new WP_Error(
				'invalid_post_type',
				__( 'Invalid or unsupported post type.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		$fields = array();
		foreach ( $this->field_registry->get_fields( $post_type ) as $field ) {
			unset( $field['validate'] );
			$fields[] = $field;
		}

		return array(
			'post_type' => $post_type,
			'fields'    => $fields,
		);
	}

	/**
	 * Check per-post editing capability for `presswow-bulkedit/update-field`.
	 *
	 * @param mixed $input Validated input array or null during discovery.
	 * @return bool
	 */
	public function check_update_field_permission( mixed $input = null ): bool {
		if ( is_array( $input ) && isset( $input['post_id'] ) && is_scalar( $input['post_id'] ) ) {
			return current_user_can( 'edit_post', absint( $input['post_id'] ) );
		}

		return current_user_can( 'edit_posts' );
	}

	/**
	 * Execute callback for `presswow-bulkedit/update-field`.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array{post_id: int, field_key: string, field_type: string, updated: bool}|WP_Error
	 */
	public function execute_update_field( mixed $input = array() ): array|WP_Error {
		$input      = is_array( $input ) ? $input : array();
		$post_id    = isset( $input['post_id'] ) && is_scalar( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		$field_key  = isset( $input['field_key'] ) && is_string( $input['field_key'] ) ? sanitize_text_field( $input['field_key'] ) : '';
		$field_type = isset( $input['field_type'] ) && is_string( $input['field_type'] ) ? sanitize_key( $input['field_type'] ) : '';
		$operation  = isset( $input['operation'] ) && is_string( $input['operation'] ) ? sanitize_key( $input['operation'] ) : 'set';
		$value      = $input['value'] ?? null;

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error(
				'post_not_found',
				__( 'Post not found.', 'presswow-bulkedit' ),
				array( 'status' => 404 )
			);
		}

		if ( ! Field_Registry::is_supported_post_type( $post->post_type ) ) {
			return new WP_Error(
				'invalid_post_type',
				__( 'Invalid or unsupported post type.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		$field_def = $this->field_registry->get_field( $post->post_type, $field_key, $field_type );
		if ( ! $field_def ) {
			return new WP_Error(
				'unknown_field',
				__( 'Unknown field for this post type.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		$result = $this->updater->update( $post_id, $field_key, $field_type, $value, $field_def, $operation );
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
