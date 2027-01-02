<?php
/**
 * Field registry service.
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
 * @phpstan-type FieldDefinition array{name: string, key: string, type: string, field_type: string, default: bool, post_types?: array<int, string>, exclude_post_types?: array<int, string>, options?: array<int|string, string>, operations?: array<int, string>, empty_label?: string, validate?: callable, character_recommendations?: CharacterRecommendations, ai?: bool, ai_prompt?: string, ai_prompt_file?: string, ai_skills?: array<int, string>}
 */
final class Field_Registry {

	/** @var array<int, string> */
	public const EXCLUDED_POST_TYPES = array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_font_family', 'wp_font_face' );

	/** @return array<string, string> */
	public static function get_supported_post_type_names(): array {
		return array_diff_key( get_post_types( array( 'show_ui' => true ), 'names' ), array_flip( self::EXCLUDED_POST_TYPES ) );
	}

	/** @return array<string, WP_Post_Type> */
	public static function get_supported_post_type_objects(): array {
		return array_filter(
			array_diff_key( get_post_types( array( 'show_ui' => true ), 'objects' ), array_flip( self::EXCLUDED_POST_TYPES ) ),
			static fn( mixed $pt ): bool => $pt instanceof WP_Post_Type
		);
	}

	public static function is_supported_post_type( string $post_type ): bool {
		if ( '' === $post_type || in_array( $post_type, self::EXCLUDED_POST_TYPES, true ) ) {
			return false;
		}
		$obj = get_post_type_object( $post_type );
		return $obj instanceof WP_Post_Type && $obj->show_ui;
	}

	/** @return array<int, FieldDefinition> */
	public function get_fields( string $post_type ): array {
		$fields = array_merge(
			'attachment' === $post_type ? $this->get_attachment_fields() : $this->get_default_fields(),
			$this->get_taxonomy_fields( $post_type )
		);

		/** @param array<int, FieldDefinition> $fields */
		$fields = apply_filters( 'pwbulk_register_fields', $fields, $post_type );
		if ( ! is_array( $fields ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$fields,
				static fn( array $field ): bool => is_array( $field['post_types'] ?? null )
					? in_array( $post_type, $field['post_types'], true )
					: ( ! is_array( $field['exclude_post_types'] ?? null ) || ! in_array( $post_type, $field['exclude_post_types'], true ) )
			)
		);
	}

	/** @return FieldDefinition|null */
	public function get_field( string $post_type, string $field_key, string $field_type ): ?array {
		foreach ( $this->get_fields( $post_type ) as $field ) {
			if ( $field['key'] === $field_key && $field['field_type'] === $field_type ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $extra
	 * @return FieldDefinition
	 */
	private function field( string $key, string $name, string $type, bool $is_default, string $field_type = 'post_field', array $extra = array() ): array {
		return array_merge(
			array(
				'name'       => $name,
				'key'        => $key,
				'type'       => $type,
				'field_type' => $field_type,
				'default'    => $is_default,
			),
			$extra
		);
	}

	/** @return array<int, FieldDefinition> */
	private function get_default_fields(): array {
		$statuses = array(
			'publish' => __( 'Published', 'presswow-bulkedit' ),
			'draft'   => __( 'Draft', 'presswow-bulkedit' ),
			'pending' => __( 'Pending', 'presswow-bulkedit' ),
			'private' => __( 'Private', 'presswow-bulkedit' ),
		);
		return array(
			$this->field( 'post_title', __( 'Title', 'presswow-bulkedit' ), 'text', true, 'post_field', array( 'character_recommendations' => $this->char_rec( 50, 60 ) ) ),
			$this->field( 'post_excerpt', __( 'Excerpt', 'presswow-bulkedit' ), 'textarea', true, 'post_field', array( 'character_recommendations' => $this->char_rec( 120, 160 ) ) ),
			$this->field( 'post_date', __( 'Date', 'presswow-bulkedit' ), 'datetime', true ),
			$this->field( 'post_status', __( 'Status', 'presswow-bulkedit' ), 'select', false, 'post_field', array( 'options' => $statuses ) ),
			$this->field( 'post_author', __( 'Author', 'presswow-bulkedit' ), 'select', false, 'post_field', array( 'options' => array() ) ),
			$this->field( 'post_name', __( 'Slug', 'presswow-bulkedit' ), 'text', false ),
		);
	}

	/** @return CharacterRecommendations */
	private function char_rec( int $min, int $max ): array {
		return array(
			'optimal' => "{$min}-{$max}",
			'buckets' => array(
				'red'    => array( array( 'max' => 0 ), array( 'min' => $max + 1 ) ),
				'yellow' => array(
					array(
						'min' => 1,
						'max' => $min - 1,
					),
				),
				'green'  => array(
					array(
						'min' => $min,
						'max' => $max,
					),
				),
			),
		);
	}

	/** @return array<int, FieldDefinition> */
	private function get_attachment_fields(): array {
		return array(
			$this->field( '_thumbnail', __( 'Thumbnail', 'presswow-bulkedit' ), 'thumbnail', true, 'display' ),
			$this->field( '_wp_attachment_image_alt', __( 'Alt Text', 'presswow-bulkedit' ), 'text', true, 'meta' ),
			$this->field( 'post_excerpt', __( 'Caption', 'presswow-bulkedit' ), 'textarea', true ),
			$this->field( 'post_title', __( 'Title', 'presswow-bulkedit' ), 'text', false ),
			$this->field( 'post_content', __( 'Description', 'presswow-bulkedit' ), 'textarea', false ),
			$this->field( 'post_date', __( 'Date', 'presswow-bulkedit' ), 'datetime', false ),
			$this->field( 'post_name', __( 'Slug', 'presswow-bulkedit' ), 'text', false ),
		);
	}

	/** @return array<int, FieldDefinition> */
	private function get_taxonomy_fields( string $post_type ): array {
		$fields = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( $tax instanceof WP_Taxonomy && $tax->show_ui ) {
				$fields[] = $this->field( $tax->name, $tax->labels->name, $tax->hierarchical ? 'taxonomy_hierarchical' : 'taxonomy_flat', in_array( $tax->name, array( 'category', 'post_tag' ), true ), 'taxonomy' );
			}
		}
		return $fields;
	}
}
