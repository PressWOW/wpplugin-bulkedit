<?php
/**
 * Post updater service.
 *
 * Handles updating post fields, meta fields, and taxonomy terms
 * with proper sanitization for each field type.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Error;
use WP_Post;
use WP_Taxonomy;

/**
 * Updates individual post fields with sanitization.
 *
 * @phpstan-import-type FieldDefinition from Field_Registry
 */
final class Post_Updater {

	/**
	 * Update a single field on a single post.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $field_key  The field key (post_title, taxonomy slug, or meta key).
	 * @param string $field_type One of: post_field, taxonomy, meta.
	 * @param mixed  $value      The new value.
	 * @param FieldDefinition $field_def The field definition from Field_Registry.
	 * @param string $operation  Optional operation for array-backed meta fields.
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	public function update( int $post_id, string $field_key, string $field_type, mixed $value, array $field_def, string $operation = 'set' ): true|WP_Error {
		// Run the field's validation callback if provided.
		if ( ! empty( $field_def['validate'] ) ) {
			$result = call_user_func( $field_def['validate'], $value, $post_id, $field_def );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return match ( $field_type ) {
			'post_field' => $this->update_post_field( $post_id, $field_key, $value, $field_def ),
			'taxonomy'   => $this->update_taxonomy( $post_id, $field_key, $value, $field_def ),
			'meta'       => $this->update_meta( $post_id, $field_key, $value, $field_def, $operation ),
			default      => new WP_Error(
				'invalid_field_type',
				__( 'Invalid field type.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			),
		};
	}

	/**
	 * Update a core post field.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $field_key The post field key (post_title, post_excerpt, etc.).
	 * @param mixed  $value     The new value.
	 * @param FieldDefinition $field_def The field definition.
	 * @return true|WP_Error
	 */
	private function update_post_field( int $post_id, string $field_key, mixed $value, array $field_def ): true|WP_Error {
		$allowed_fields = array( 'post_title', 'post_excerpt', 'post_content', 'post_date', 'post_status', 'post_author', 'post_name' );

		if ( ! in_array( $field_key, $allowed_fields, true ) ) {
			return new WP_Error(
				'invalid_post_field',
				__( 'Invalid post field.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		if ( ! is_scalar( $value ) && null !== $value ) {
			return new WP_Error(
				'invalid_value',
				__( 'Field value must be a scalar.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error(
				'post_not_found',
				__( 'Post not found.', 'presswow-bulkedit' ),
				array( 'status' => 404 )
			);
		}

		$post_type_obj = get_post_type_object( $post->post_type );
		$sanitized     = $this->sanitize_value( $value, $field_def['type'] );

		// Validate select field options (post_author is validated separately below).
		if ( 'select' === $field_def['type'] && ! empty( $field_def['options'] ) && is_array( $field_def['options'] ) && ! $this->is_allowed_option( (string) $sanitized, $field_def['options'] ) ) {
			return new WP_Error(
				'invalid_option',
				__( 'Invalid option selected.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		// Enforce post-type publish_posts capability for publishing statuses.
		if ( 'post_status' === $field_key && in_array( (string) $sanitized, array( 'publish', 'future', 'private' ), true ) ) {
			$publish_cap = ( $post_type_obj && isset( $post_type_obj->cap->publish_posts ) ) ? (string) $post_type_obj->cap->publish_posts : 'publish_posts';
			if ( ! current_user_can( $publish_cap ) ) {
				return new WP_Error(
					'forbidden',
					__( 'You do not have permission to publish this post.', 'presswow-bulkedit' ),
					array( 'status' => 403 )
				);
			}
		}

		// Special handling for post_author: enforce post-type edit_others_posts and validate target user.
		if ( 'post_author' === $field_key ) {
			$edit_others_cap = ( $post_type_obj && isset( $post_type_obj->cap->edit_others_posts ) ) ? (string) $post_type_obj->cap->edit_others_posts : 'edit_others_posts';
			if ( ! current_user_can( $edit_others_cap ) ) {
				return new WP_Error(
					'forbidden',
					__( 'You do not have permission to change the post author.', 'presswow-bulkedit' ),
					array( 'status' => 403 )
				);
			}

			$author_id = absint( $sanitized );
			$user      = get_userdata( $author_id );

			if ( ! $user ) {
				return new WP_Error(
					'invalid_author',
					__( 'Invalid author.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			$edit_posts_cap = ( $post_type_obj && isset( $post_type_obj->cap->edit_posts ) ) ? (string) $post_type_obj->cap->edit_posts : 'edit_posts';
			if ( ! user_can( $author_id, $edit_posts_cap ) ) {
				return new WP_Error(
					'invalid_author',
					__( 'The selected user cannot author posts.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			$sanitized = $author_id;
		}

		// Special handling for post_date: reject empty dates and convert datetime-local format to MySQL format.
		if ( 'post_date' === $field_key ) {
			$date_value = trim( (string) $sanitized );

			if ( '' === $date_value ) {
				return new WP_Error(
					'invalid_date',
					__( 'Invalid date format.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			// HTML datetime-local sends "YYYY-MM-DDTHH:MM"; replace T with space.
			$date_value = str_replace( 'T', ' ', $date_value );

			// Append seconds if missing (datetime-local omits ":SS").
			if ( strlen( $date_value ) < 19 ) {
				$date_value .= ':00';
			}

			// Validate the datetime format.
			$dt = \DateTime::createFromFormat( 'Y-m-d H:i:s', $date_value );
			if ( ! $dt || $dt->format( 'Y-m-d H:i:s' ) !== $date_value ) {
				return new WP_Error(
					'invalid_date',
					__( 'Invalid date format.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			$sanitized = $date_value;
		}

		$update_data = array(
			'ID'       => $post_id,
			$field_key => $sanitized,
		);

		// When updating post_date, sync GMT and tell WordPress to respect our date.
		if ( 'post_date' === $field_key ) {
			$update_data['edit_date']     = true;
			$update_data['post_date_gmt'] = get_gmt_from_date( (string) $sanitized );
		}

		$result = wp_update_post( $update_data, true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Update taxonomy terms on a post.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy The taxonomy slug.
	 * @param mixed  $value    Term IDs (array of int) or comma-separated term names (string).
	 * @param FieldDefinition $field_def The field definition.
	 * @return true|WP_Error
	 */
	private function update_taxonomy( int $post_id, string $taxonomy, mixed $value, array $field_def ): true|WP_Error {
		$taxonomy_obj = get_taxonomy( $taxonomy );
		if ( ! $taxonomy_obj instanceof WP_Taxonomy ) {
			return new WP_Error(
				'invalid_taxonomy',
				__( 'Invalid taxonomy.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		$assign_cap = isset( $taxonomy_obj->cap->assign_terms ) ? (string) $taxonomy_obj->cap->assign_terms : 'assign_terms';
		if ( ! current_user_can( $assign_cap ) ) {
			return new WP_Error(
				'forbidden',
				__( 'You do not have permission to assign terms for this taxonomy.', 'presswow-bulkedit' ),
				array( 'status' => 403 )
			);
		}

		$is_hierarchical = 'taxonomy_hierarchical' === $field_def['type'];

		if ( $is_hierarchical ) {
			if ( ! is_array( $value ) ) {
				return new WP_Error(
					'invalid_value',
					__( 'Hierarchical taxonomy fields require an array of term IDs.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			$terms = array();
			foreach ( $value as $term_id ) {
				if ( ! is_scalar( $term_id ) ) {
					return new WP_Error(
						'invalid_value',
						__( 'Hierarchical taxonomy fields require an array of term IDs.', 'presswow-bulkedit' ),
						array( 'status' => 400 )
					);
				}

				$id = absint( $term_id );
				if ( $id > 0 ) {
					$terms[] = $id;
				}
			}
		} else {
			if ( ! is_scalar( $value ) && null !== $value ) {
				return new WP_Error(
					'invalid_value',
					__( 'Field value must be a scalar.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			$raw       = null === $value ? '' : (string) $value;
			$raw_terms = explode( ',', $raw );
			$trimmed   = array_map( 'trim', $raw_terms );
			$terms     = array_values( array_filter( array_map( 'sanitize_text_field', $trimmed ) ) );
		}

		$result = wp_set_object_terms( $post_id, $terms, $taxonomy );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Update a post meta field.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $meta_key  The meta key.
	 * @param mixed  $value     The new value.
	 * @param FieldDefinition $field_def The field definition.
	 * @param string $operation Optional operation for array-backed fields.
	 * @return true|WP_Error
	 */
	private function update_meta( int $post_id, string $meta_key, mixed $value, array $field_def, string $operation ): true|WP_Error {
		if ( 'multi_select' === $field_def['type'] ) {
			if ( ! is_array( $value ) ) {
				return new WP_Error(
					'invalid_multi_select_value',
					__( 'Multi-select fields require an array payload.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			foreach ( $value as $item ) {
				if ( ! is_scalar( $item ) && null !== $item ) {
					return new WP_Error(
						'invalid_multi_select_value',
						__( 'Multi-select fields require an array payload.', 'presswow-bulkedit' ),
						array( 'status' => 400 )
					);
				}
			}

			$allowed_operations = $this->get_multi_select_allowed_operations( $field_def );
			if ( ! in_array( $operation, $allowed_operations, true ) ) {
				return new WP_Error(
					'invalid_multi_select_operation',
					__( 'Invalid multi-select operation.', 'presswow-bulkedit' ),
					array( 'status' => 400 )
				);
			}

			$sanitized = $this->sanitize_string_array( $value );

			if ( ! empty( $field_def['options'] ) && is_array( $field_def['options'] ) ) {
				foreach ( $sanitized as $option_value ) {
					if ( ! $this->is_allowed_option( $option_value, $field_def['options'] ) ) {
						return new WP_Error(
							'invalid_option',
							__( 'Invalid option selected.', 'presswow-bulkedit' ),
							array( 'status' => 400 )
						);
					}
				}
			}

			$current = $this->sanitize_string_array( get_post_meta( $post_id, $meta_key, true ) );
			$updated = match ( $operation ) {
				'add'    => $this->sanitize_string_array( array_merge( $current, $sanitized ) ),
				'remove' => array_values(
					array_filter(
						$current,
						fn( string $item ): bool => ! in_array( $item, $sanitized, true )
					)
				),
				default  => $sanitized,
			};

			update_post_meta( $post_id, $meta_key, $updated );

			return true;
		}

		if ( ! is_scalar( $value ) && null !== $value ) {
			return new WP_Error(
				'invalid_value',
				__( 'Field value must be a scalar.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		$sanitized = $this->sanitize_value( $value, $field_def['type'] );

		if ( 'select' === $field_def['type'] && ! empty( $field_def['options'] ) && is_array( $field_def['options'] ) && ! $this->is_allowed_option( (string) $sanitized, $field_def['options'] ) ) {
			return new WP_Error(
				'invalid_option',
				__( 'Invalid option selected.', 'presswow-bulkedit' ),
				array( 'status' => 400 )
			);
		}

		update_post_meta( $post_id, $meta_key, $sanitized );

		return true;
	}

	/**
	 * Check whether a submitted value matches a configured option key.
	 *
	 * @param string                    $value   Sanitized option value.
	 * @param array<int|string, mixed>  $options Option key => label map.
	 * @return bool
	 */
	private function is_allowed_option( string $value, array $options ): bool {
		$allowed_keys = array_map( 'strval', array_keys( $options ) );

		return in_array( $value, $allowed_keys, true );
	}

	/**
	 * Resolve allowed multi-select operations from a field definition.
	 *
	 * @param FieldDefinition $field_def Field definition.
	 * @return array<int, string>
	 */
	private function get_multi_select_allowed_operations( array $field_def ): array {
		if ( ! array_key_exists( 'operations', $field_def ) || ! is_array( $field_def['operations'] ) ) {
			return array( 'set', 'add', 'remove' );
		}

		$allowed = array();

		foreach ( $field_def['operations'] as $operation ) {
			if ( ! is_scalar( $operation ) && null !== $operation ) {
				continue;
			}

			$normalized = sanitize_key( (string) $operation );

			if ( in_array( $normalized, array( 'set', 'add', 'remove' ), true ) && ! in_array( $normalized, $allowed, true ) ) {
				$allowed[] = $normalized;
			}
		}

		if ( empty( $allowed ) ) {
			return array( 'set' );
		}

		return $allowed;
	}

	/**
	 * Sanitize a value based on field type.
	 *
	 * @param mixed  $value The raw value.
	 * @param string $type  The field type (text, textarea, number, date, etc.).
	 * @return mixed The sanitized value.
	 */
	private function sanitize_value( mixed $value, string $type ): mixed {
		return match ( $type ) {
			'textarea' => sanitize_textarea_field( (string) $value ),
			'multi_select' => $this->sanitize_string_array( $value ),
			'number'   => is_numeric( $value ) ? ( str_contains( (string) $value, '.' ) ? (float) $value : (int) $value ) : 0,
			'checkbox' => (bool) $value,
			'url'      => esc_url_raw( (string) $value ),
			'email'    => sanitize_email( (string) $value ),
			default    => sanitize_text_field( (string) $value ),
		};
	}

	/**
	 * Normalize a raw value to a unique string array.
	 *
	 * @param mixed $value Raw input.
	 * @return array<int, string>
	 */
	private function sanitize_string_array( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$sanitized = array();

		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) && null !== $item ) {
				continue;
			}

			$normalized = sanitize_text_field( (string) $item );

			if ( '' === $normalized || in_array( $normalized, $sanitized, true ) ) {
				continue;
			}

			$sanitized[] = $normalized;
		}

		return $sanitized;
	}
}
