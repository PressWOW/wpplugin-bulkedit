<?php
/**
 * Field registry service.
 *
 * Manages field definitions for bulk editing, including default WordPress fields,
 * taxonomy fields, and custom fields registered via the pwbulk_register_fields filter.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Post_Type;
use WP_Taxonomy;

/**
 * Manages available fields for bulk editing.
 *
 * @phpstan-type CharacterRecommendationRule array{operator?: string, value?: int|string, min?: int|string, max?: int|string}
 * @phpstan-type CharacterRecommendations array{optimal?: string|array{label?: string}, buckets?: array<string, array<int, CharacterRecommendationRule>>}
 * @phpstan-type FieldDefinition array{name: string, key: string, type: string, field_type: string, default: bool, post_types?: array<int, string>, exclude_post_types?: array<int, string>, options?: array<int|string, string>, operations?: array<int, string>, empty_label?: string, validate?: callable, character_recommendations?: CharacterRecommendations}
 */
final class Field_Registry {

	/**
	 * Internal Full Site Editing / block post types excluded from Bulk Edit.
	 *
	 * @var array<int, string>
	 */
	public const EXCLUDED_POST_TYPES = array(
		'wp_block',
		'wp_navigation',
		'wp_template',
		'wp_template_part',
		'wp_font_family',
		'wp_font_face',
	);

	/**
	 * Return UI-visible post type slugs eligible for Bulk Edit.
	 *
	 * @return array<string, string>
	 */
	public static function get_supported_post_type_names(): array {
		$post_types = get_post_types( array( 'show_ui' => true ), 'names' );

		return array_diff_key( $post_types, array_flip( self::EXCLUDED_POST_TYPES ) );
	}

	/**
	 * Return UI-visible post type objects eligible for Bulk Edit.
	 *
	 * @return array<string, WP_Post_Type>
	 */
	public static function get_supported_post_type_objects(): array {
		$post_types = get_post_types( array( 'show_ui' => true ), 'objects' );
		$supported  = array();

		foreach ( $post_types as $slug => $post_type_obj ) {
			if ( ! $post_type_obj instanceof WP_Post_Type ) {
				continue;
			}

			if ( in_array( $post_type_obj->name, self::EXCLUDED_POST_TYPES, true ) ) {
				continue;
			}

			$supported[ (string) $slug ] = $post_type_obj;
		}

		return $supported;
	}

	/**
	 * Determine whether a post type slug is UI-visible and not excluded from Bulk Edit.
	 *
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	public static function is_supported_post_type( string $post_type ): bool {
		if ( '' === $post_type || in_array( $post_type, self::EXCLUDED_POST_TYPES, true ) ) {
			return false;
		}

		$post_type_obj = get_post_type_object( $post_type );

		return $post_type_obj instanceof WP_Post_Type && $post_type_obj->show_ui;
	}

	/**
	 * Get all available fields for a post type.
	 *
	 * @param string $post_type The post type slug.
	 * @return array<int, FieldDefinition>
	 */
	public function get_fields( string $post_type ): array {
		$fields = 'attachment' === $post_type
		? $this->get_attachment_fields()
		: $this->get_default_fields();
		$fields = array_merge( $fields, $this->get_taxonomy_fields( $post_type ) );

		/**
		 * Filter the available fields for bulk editing.
		 *
		 * Allows other plugins to register additional meta fields for bulk editing.
		 * Each field definition must include: name, key, type, field_type, default.
		 *
		 * Optional post-type scoping keys:
		 * - `post_types`         (string[]) Show the field only for these post types.
		 * - `exclude_post_types` (string[]) Hide the field for these post types.
		 * When both are present, `post_types` takes precedence.
		 *
		 * @since 1.0.0
		 *
			 * @param array<int, FieldDefinition> $fields    Array of field definitions.
		 * @param string $post_type The current post type slug.
		 */
		$fields = apply_filters( 'pwbulk_register_fields', $fields, $post_type );

		if ( ! is_array( $fields ) ) {
			return array();
		}

		return $this->filter_fields_by_post_type( $fields, $post_type );
	}

	/**
	 * Get a single field definition by key and field type.
	 *
	 * @param string $post_type  The post type slug.
	 * @param string $field_key  The field key.
	 * @param string $field_type The field type (post_field, taxonomy, meta).
	 * @return FieldDefinition|null The field definition or null if not found.
	 */
	public function get_field( string $post_type, string $field_key, string $field_type ): ?array {
		$fields = $this->get_fields( $post_type );

		foreach ( $fields as $field ) {
			if ( $field['key'] === $field_key && $field['field_type'] === $field_type ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * Get default WordPress post fields.
	 *
	 * @return array<int, FieldDefinition>
	 */
	private function get_default_fields(): array {
		return array(
			array(
				'name'                      => __( 'Title', 'presswow-bulkedit' ),
				'key'                       => 'post_title',
				'type'                      => 'text',
				'field_type'                => 'post_field',
				'default'                   => true,
				'character_recommendations' => $this->get_character_recommendations( 50, 60 ),
			),
			array(
				'name'                      => __( 'Excerpt', 'presswow-bulkedit' ),
				'key'                       => 'post_excerpt',
				'type'                      => 'textarea',
				'field_type'                => 'post_field',
				'default'                   => true,
				'character_recommendations' => $this->get_character_recommendations( 120, 160 ),
			),
			array(
				'name'       => __( 'Date', 'presswow-bulkedit' ),
				'key'        => 'post_date',
				'type'       => 'datetime',
				'field_type' => 'post_field',
				'default'    => true,
			),
			array(
				'name'       => __( 'Status', 'presswow-bulkedit' ),
				'key'        => 'post_status',
				'type'       => 'select',
				'field_type' => 'post_field',
				'default'    => false,
				'options'    => array(
					'publish' => __( 'Published', 'presswow-bulkedit' ),
					'draft'   => __( 'Draft', 'presswow-bulkedit' ),
					'pending' => __( 'Pending', 'presswow-bulkedit' ),
					'private' => __( 'Private', 'presswow-bulkedit' ),
				),
			),
			array(
				'name'       => __( 'Author', 'presswow-bulkedit' ),
				'key'        => 'post_author',
				'type'       => 'select',
				'field_type' => 'post_field',
				'default'    => false,
				'options'    => array(),
			),
			array(
				'name'       => __( 'Slug', 'presswow-bulkedit' ),
				'key'        => 'post_name',
				'type'       => 'text',
				'field_type' => 'post_field',
				'default'    => false,
			),
		);
	}

	/**
	 * Get character recommendations for a text field.
	 *
	 * @param int $optimal_min Minimum optimal character count.
	 * @param int $optimal_max Maximum optimal character count.
	 * @return array<string, mixed>
	 */
	private function get_character_recommendations( int $optimal_min, int $optimal_max ): array {
		return array(
			'optimal' => array(
				'label' => "{$optimal_min}-{$optimal_max}",
			),
			'buckets' => array(
				'red'    => array(
					array(
						'operator' => 'lte',
						'value'    => 0,
					),
					array(
						'operator' => 'gt',
						'value'    => $optimal_max,
					),
				),
				'yellow' => array(
					array(
						'operator' => 'between',
						'min'      => 1,
						'max'      => $optimal_min - 1,
					),
				),
				'green'  => array(
					array(
						'operator' => 'between',
						'min'      => $optimal_min,
						'max'      => $optimal_max,
					),
				),
			),
		);
	}

	/**
	 * Get fields for the attachment (media) post type.
	 *
	 * @return array<int, FieldDefinition>
	 */
	private function get_attachment_fields(): array {
		return array(
			array(
				'name'       => __( 'Thumbnail', 'presswow-bulkedit' ),
				'key'        => '_thumbnail',
				'type'       => 'thumbnail',
				'field_type' => 'display',
				'default'    => true,
			),
			array(
				'name'       => __( 'Alt Text', 'presswow-bulkedit' ),
				'key'        => '_wp_attachment_image_alt',
				'type'       => 'text',
				'field_type' => 'meta',
				'default'    => true,
			),
			array(
				'name'       => __( 'Caption', 'presswow-bulkedit' ),
				'key'        => 'post_excerpt',
				'type'       => 'textarea',
				'field_type' => 'post_field',
				'default'    => true,
			),
			array(
				'name'       => __( 'Title', 'presswow-bulkedit' ),
				'key'        => 'post_title',
				'type'       => 'text',
				'field_type' => 'post_field',
				'default'    => false,
			),
			array(
				'name'       => __( 'Description', 'presswow-bulkedit' ),
				'key'        => 'post_content',
				'type'       => 'textarea',
				'field_type' => 'post_field',
				'default'    => false,
			),
			array(
				'name'       => __( 'Date', 'presswow-bulkedit' ),
				'key'        => 'post_date',
				'type'       => 'datetime',
				'field_type' => 'post_field',
				'default'    => false,
			),
			array(
				'name'       => __( 'Slug', 'presswow-bulkedit' ),
				'key'        => 'post_name',
				'type'       => 'text',
				'field_type' => 'post_field',
				'default'    => false,
			),
		);
	}

	/**
	 * Get taxonomy fields for a post type.
	 *
	 * @param string $post_type The post type slug.
	 * @return array<int, FieldDefinition>
	 */
	private function get_taxonomy_fields( string $post_type ): array {
		$fields     = array();
		$taxonomies = get_object_taxonomies( $post_type, 'objects' );

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! $taxonomy instanceof WP_Taxonomy || ! $taxonomy->show_ui ) {
				continue;
			}

			$is_default = in_array( $taxonomy->name, array( 'category', 'post_tag' ), true );

			$fields[] = array(
				'name'       => $taxonomy->labels->name,
				'key'        => $taxonomy->name,
				'type'       => $taxonomy->hierarchical ? 'taxonomy_hierarchical' : 'taxonomy_flat',
				'field_type' => 'taxonomy',
				'default'    => $is_default,
			);
		}

		return $fields;
	}

	/**
	 * Filter fields by post-type scoping keys.
	 *
	 * Fields may declare `post_types` (whitelist) or `exclude_post_types`
	 * (blacklist). When both are present, `post_types` takes precedence.
	 *
	 * @param array<int, FieldDefinition> $fields    Field definitions.
	 * @param string                      $post_type Current post type.
	 * @return array<int, FieldDefinition> Filtered fields (re-indexed).
	 */
	private function filter_fields_by_post_type( array $fields, string $post_type ): array {
		return array_values(
			array_filter(
				$fields,
				static function ( array $field ) use ( $post_type ): bool {
					$whitelist = $field['post_types'] ?? null;
					$blacklist = $field['exclude_post_types'] ?? null;

					if ( is_array( $whitelist ) ) {
						return in_array( $post_type, $whitelist, true );
					}

					if ( is_array( $blacklist ) ) {
						return ! in_array( $post_type, $blacklist, true );
					}

					return true;
				}
			)
		);
	}
}
