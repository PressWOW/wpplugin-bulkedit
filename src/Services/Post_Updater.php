<?php
/**
 * Post updater service.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Error;
use WP_Post;
use WP_Taxonomy;

/**
 * Validates, sanitizes, and persists individual post field, taxonomy, and meta updates.
 *
 * @phpstan-import-type FieldDefinition from Field_Registry
 */
final class Post_Updater {

	/** @var array<int, string> */
	private const ALLOWED_POST_FIELDS = array( 'post_title', 'post_excerpt', 'post_content', 'post_date', 'post_status', 'post_author', 'post_name' );

	/** @var array<int, string> */
	private const MULTI_SELECT_OPERATIONS = array( 'set', 'add', 'remove' );

	/** @return array<string, array<string, mixed>> */
	public static function get_update_field_schema(): array {
		$scalar = array( 'string', 'integer', 'number', 'boolean', 'null' );
		return array(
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
				'type'        => array_merge( $scalar, array( 'array' ) ),
				'items'       => array( 'type' => $scalar ),
				'description' => __( 'New field value.', 'presswow-bulkedit' ),
			),
			'operation'  => array(
				'type'        => 'string',
				'enum'        => self::MULTI_SELECT_OPERATIONS,
				'default'     => 'set',
				'description' => __( 'Array meta update operation.', 'presswow-bulkedit' ),
			),
		);
	}

	/**
	 * Resolve allowed multi-select operations from a field definition (defaults to `['set']`).
	 *
	 * @param array<string, mixed> $field_def
	 * @return array<int, string>
	 */
	public static function get_multi_select_allowed_operations( array $field_def ): array {
		$raw     = is_array( $field_def['operations'] ?? null ) ? $field_def['operations'] : array();
		$allowed = array();
		foreach ( $raw as $op ) {
			if ( is_scalar( $op ) ) {
				$norm = sanitize_key( (string) $op );
				if ( in_array( $norm, self::MULTI_SELECT_OPERATIONS, true ) && ! in_array( $norm, $allowed, true ) ) {
					$allowed[] = $norm;
				}
			}
		}
		return ! empty( $allowed ) ? $allowed : array( 'set' );
	}

	/** @return array<int, string> */
	public static function sanitize_string_array( mixed $value ): array {
		$sanitized = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			if ( is_scalar( $item ) ) {
				$norm = sanitize_text_field( (string) $item );
				if ( '' !== $norm && ! in_array( $norm, $sanitized, true ) ) {
					$sanitized[] = $norm;
				}
			}
		}
		return $sanitized;
	}

	public function update_registered_field( Field_Registry $field_registry, int $post_id, string $field_key, string $field_type, mixed $value, string $operation = 'set', string $missing_post_code = 'post_not_found', string $unknown_field_code = 'unknown_field' ): true|WP_Error {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return $this->error( $missing_post_code, __( 'Post not found.', 'presswow-bulkedit' ), 404 );
		}
		if ( ! Field_Registry::is_supported_post_type( $post->post_type ) ) {
			return $this->error( 'invalid_post_type', __( 'Invalid or unsupported post type.', 'presswow-bulkedit' ) );
		}
		$field_def = $field_registry->get_field( $post->post_type, $field_key, $field_type );
		if ( ! $field_def ) {
			return $this->error( $unknown_field_code, __( 'Unknown field for this post type.', 'presswow-bulkedit' ) );
		}
		return $this->update( $post_id, $field_key, $field_type, $value, $field_def, $operation );
	}

	/** @param FieldDefinition $field_def */
	public function update( int $post_id, string $field_key, string $field_type, mixed $value, array $field_def, string $operation = 'set' ): true|WP_Error {
		if ( ! empty( $field_def['validate'] ) ) {
			$result = ( $field_def['validate'] )( $value, $post_id, $field_def );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return match ( $field_type ) {
			'post_field' => $this->update_post_field( $post_id, $field_key, $value, $field_def ),
			'taxonomy'   => $this->update_taxonomy( $post_id, $field_key, $value, $field_def ),
			'meta'       => $this->update_meta( $post_id, $field_key, $value, $field_def, $operation ),
			default      => $this->error( 'invalid_field_type', __( 'Invalid field type.', 'presswow-bulkedit' ) ),
		};
	}

	/** @param FieldDefinition $field_def */
	private function update_post_field( int $post_id, string $field_key, mixed $value, array $field_def ): true|WP_Error {
		if ( ! in_array( $field_key, self::ALLOWED_POST_FIELDS, true ) ) {
			return $this->error( 'invalid_post_field', __( 'Invalid post field.', 'presswow-bulkedit' ) );
		}
		if ( ! is_scalar( $value ) && null !== $value ) {
			return $this->error( 'invalid_value', __( 'Field value must be a scalar.', 'presswow-bulkedit' ) );
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return $this->error( 'post_not_found', __( 'Post not found.', 'presswow-bulkedit' ), 404 );
		}

		$caps      = get_post_type_object( $post->post_type )->cap ?? null;
		$sanitized = $this->sanitize_value( $value, $field_def['type'] );
		if ( 'select' === $field_def['type'] && ! empty( $field_def['options'] ) && ! array_key_exists( (string) $sanitized, $field_def['options'] ) ) {
			return $this->error( 'invalid_option', __( 'Invalid option selected.', 'presswow-bulkedit' ) );
		}
		if ( 'post_status' === $field_key && in_array( (string) $sanitized, array( 'publish', 'future', 'private' ), true ) && ! current_user_can( (string) ( $caps->publish_posts ?? 'publish_posts' ) ) ) {
			return $this->error( 'forbidden', __( 'You do not have permission to publish this post.', 'presswow-bulkedit' ), 403 );
		}
		if ( 'post_author' === $field_key ) {
			if ( ! current_user_can( (string) ( $caps->edit_others_posts ?? 'edit_others_posts' ) ) ) {
				return $this->error( 'forbidden', __( 'You do not have permission to change the post author.', 'presswow-bulkedit' ), 403 );
			}
			$author_id = absint( $sanitized );
			if ( ! get_userdata( $author_id ) || ! user_can( $author_id, (string) ( $caps->edit_posts ?? 'edit_posts' ) ) ) {
				return $this->error( 'invalid_author', __( 'Invalid author.', 'presswow-bulkedit' ) );
			}
			$sanitized = $author_id;
		}

		$update_data = array(
			'ID'       => $post_id,
			$field_key => $sanitized,
		);
		if ( 'post_date' === $field_key ) {
			$date_value = str_replace( 'T', ' ', trim( (string) $sanitized ) );
			if ( '' !== $date_value && strlen( $date_value ) < 19 ) {
				$date_value .= ':00';
			}
			$dt = '' !== $date_value ? \DateTime::createFromFormat( 'Y-m-d H:i:s', $date_value ) : false;
			if ( ! $dt || $dt->format( 'Y-m-d H:i:s' ) !== $date_value ) {
				return $this->error( 'invalid_date', __( 'Invalid date format.', 'presswow-bulkedit' ) );
			}
			$update_data['post_date']     = $date_value;
			$update_data['edit_date']     = true;
			$update_data['post_date_gmt'] = get_gmt_from_date( $date_value );
		}

		$result = wp_update_post( wp_slash( $update_data ), true );
		return is_wp_error( $result ) ? $result : true;
	}

	/** @param FieldDefinition $field_def */
	private function update_taxonomy( int $post_id, string $taxonomy, mixed $value, array $field_def ): true|WP_Error {
		$taxonomy_obj = get_taxonomy( $taxonomy );
		if ( ! $taxonomy_obj instanceof WP_Taxonomy ) {
			return $this->error( 'invalid_taxonomy', __( 'Invalid taxonomy.', 'presswow-bulkedit' ) );
		}
		if ( ! current_user_can( (string) ( $taxonomy_obj->cap->assign_terms ?? 'assign_terms' ) ) ) {
			return $this->error( 'forbidden', __( 'You do not have permission to assign terms for this taxonomy.', 'presswow-bulkedit' ), 403 );
		}

		if ( 'taxonomy_hierarchical' === $field_def['type'] ) {
			if ( ! is_array( $value ) ) {
				return $this->error( 'invalid_value', __( 'Hierarchical taxonomy fields require an array of term IDs.', 'presswow-bulkedit' ) );
			}
			$terms = array();
			foreach ( $value as $term_id ) {
				if ( ! is_scalar( $term_id ) ) {
					return $this->error( 'invalid_value', __( 'Hierarchical taxonomy fields require an array of term IDs.', 'presswow-bulkedit' ) );
				}
				if ( absint( $term_id ) > 0 ) {
					$terms[] = absint( $term_id );
				}
			}
		} else {
			if ( ! is_scalar( $value ) && null !== $value ) {
				return $this->error( 'invalid_value', __( 'Field value must be a scalar.', 'presswow-bulkedit' ) );
			}
			$terms = array_values( array_filter( array_map( static fn( string $t ): string => sanitize_text_field( trim( $t ) ), explode( ',', (string) $value ) ) ) );
		}

		$result = wp_set_object_terms( $post_id, $terms, $taxonomy );
		return is_wp_error( $result ) ? $result : true;
	}

	/** @param FieldDefinition $field_def */
	private function update_meta( int $post_id, string $meta_key, mixed $value, array $field_def, string $operation ): true|WP_Error {
		$options = is_array( $field_def['options'] ?? null ) ? $field_def['options'] : array();
		if ( 'multi_select' === $field_def['type'] ) {
			if ( ! is_array( $value ) ) {
				return $this->error( 'invalid_multi_select_value', __( 'Multi-select fields require an array payload.', 'presswow-bulkedit' ) );
			}
			foreach ( $value as $item ) {
				if ( ! is_scalar( $item ) && null !== $item ) {
					return $this->error( 'invalid_multi_select_value', __( 'Multi-select fields require an array payload.', 'presswow-bulkedit' ) );
				}
			}
			if ( ! in_array( $operation, self::get_multi_select_allowed_operations( $field_def ), true ) ) {
				return $this->error( 'invalid_multi_select_operation', __( 'Invalid multi-select operation.', 'presswow-bulkedit' ) );
			}
			$sanitized = self::sanitize_string_array( $value );
			if ( ! empty( $options ) && ! empty( array_diff( $sanitized, array_map( 'strval', array_keys( $options ) ) ) ) ) {
				return $this->error( 'invalid_option', __( 'Invalid option selected.', 'presswow-bulkedit' ) );
			}
			$current = self::sanitize_string_array( get_post_meta( $post_id, $meta_key, true ) );
			$updated = match ( $operation ) {
				'add'    => array_values( array_unique( array_merge( $current, $sanitized ) ) ),
				'remove' => array_values( array_diff( $current, $sanitized ) ),
				default  => $sanitized,
			};
			update_post_meta( $post_id, wp_slash( $meta_key ), wp_slash( $updated ) );
			return true;
		}

		if ( ! is_scalar( $value ) && null !== $value ) {
			return $this->error( 'invalid_value', __( 'Field value must be a scalar.', 'presswow-bulkedit' ) );
		}
		$sanitized = $this->sanitize_value( $value, $field_def['type'] );
		if ( 'select' === $field_def['type'] && ! empty( $options ) && ! array_key_exists( (string) $sanitized, $options ) ) {
			return $this->error( 'invalid_option', __( 'Invalid option selected.', 'presswow-bulkedit' ) );
		}
		update_post_meta( $post_id, wp_slash( $meta_key ), wp_slash( $sanitized ) );
		return true;
	}

	private function sanitize_value( mixed $value, string $type ): mixed {
		return match ( $type ) {
			'textarea' => sanitize_textarea_field( (string) $value ),
			'number'   => is_numeric( $value ) ? ( str_contains( (string) $value, '.' ) ? (float) $value : (int) $value ) : 0,
			'checkbox' => (bool) $value,
			'url'      => esc_url_raw( (string) $value ),
			'email'    => sanitize_email( (string) $value ),
			default    => sanitize_text_field( (string) $value ),
		};
	}

	private function error( string $code, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
