<?php
/**
 * E2E-only helpers for PressWOW Bulk Edit.
 *
 * @package PressWOW\BulkEdit\Tests\E2E
 */

declare( strict_types=1 );

add_filter(
	'pwbulk_register_fields',
	static function ( array $fields, string $post_type ): array {
		if ( 'post' !== $post_type ) {
			return $fields;
		}

		$fields[] = array(
			'name'       => 'E2E Price',
			'key'        => '_pwbulk_e2e_price',
			'type'       => 'number',
			'field_type' => 'meta',
			'default'    => false,
			'validate'   => static function ( mixed $value ): true|\WP_Error {
				if ( ! is_numeric( $value ) || (float) $value < 0 ) {
					return new \WP_Error(
						'pwbulk_e2e_invalid_price',
						'Price must be zero or greater.',
						array( 'status' => 400 )
					);
				}

				return true;
			},
		);

		$fields[] = array(
			'name'       => 'E2E Featured',
			'key'        => '_pwbulk_e2e_featured',
			'type'       => 'checkbox',
			'field_type' => 'meta',
			'default'    => false,
		);

		$fields[] = array(
			'name'       => 'E2E Canonical',
			'key'        => '_pwbulk_e2e_canonical',
			'type'       => 'url',
			'field_type' => 'meta',
			'default'    => false,
		);

		$fields[] = array(
			'name'       => 'E2E Contact',
			'key'        => '_pwbulk_e2e_contact',
			'type'       => 'email',
			'field_type' => 'meta',
			'default'    => false,
		);

		$fields[] = array(
			'name'       => 'E2E Intent',
			'key'        => '_pwbulk_e2e_intent',
			'type'       => 'select',
			'field_type' => 'meta',
			'default'    => false,
			'options'    => array(
				'learn' => 'Learn',
				'buy'   => 'Buy',
			),
		);

		$fields[] = array(
			'name'        => 'E2E Channels',
			'key'         => '_pwbulk_e2e_channels',
			'type'        => 'multi_select',
			'field_type'  => 'meta',
			'default'     => false,
			'empty_label' => 'No channels',
			'operations'  => array( 'set', 'add', 'remove' ),
			'options'     => array(
				'newsletter' => 'Newsletter',
				'social'     => 'Social',
				'search'     => 'Search',
			),
		);

		return $fields;
	},
	10,
	2
);

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'pwbulk-e2e/v1',
			'/post-state/(?P<id>[\d]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => static function ( \WP_REST_Request $request ): bool {
					return current_user_can( 'edit_post', absint( $request['id'] ) );
				},
				'callback'            => static function ( \WP_REST_Request $request ): \WP_REST_Response {
					$post_id = absint( $request['id'] );
					$terms   = wp_get_post_terms( $post_id, 'post_tag' );

					return new \WP_REST_Response(
						array(
							'meta' => array(
								'_pwbulk_e2e_price'     => get_post_meta( $post_id, '_pwbulk_e2e_price', true ),
								'_pwbulk_e2e_featured'  => get_post_meta( $post_id, '_pwbulk_e2e_featured', true ),
								'_pwbulk_e2e_canonical' => get_post_meta( $post_id, '_pwbulk_e2e_canonical', true ),
								'_pwbulk_e2e_contact'   => get_post_meta( $post_id, '_pwbulk_e2e_contact', true ),
								'_pwbulk_e2e_intent'    => get_post_meta( $post_id, '_pwbulk_e2e_intent', true ),
								'_pwbulk_e2e_channels'  => get_post_meta( $post_id, '_pwbulk_e2e_channels', true ),
							),
							'tags' => is_wp_error( $terms )
							? array()
							: array_map(
								static fn( \WP_Term $term ): array => array(
									'id'   => $term->term_id,
									'name' => $term->name,
									'slug' => $term->slug,
								),
								$terms
							),
						)
					);
				},
				'args'                => array(
					'id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'pwbulk-test/v1',
			'/reset',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function (): \WP_REST_Response {
					global $wpdb;

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- E2E test-only full reset.
					$post_ids = $wpdb->get_col(
						"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'post', 'page', 'attachment' )"
					);
					foreach ( (array) $post_ids as $post_id ) {
						wp_delete_post( (int) $post_id, true );
					}

					$default_cat = (int) get_option( 'default_category', 1 );
					foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
						$term_ids = get_terms(
							array(
								'taxonomy'   => $taxonomy,
								'hide_empty' => false,
								'fields'     => 'ids',
							)
						);
						if ( is_array( $term_ids ) ) {
							foreach ( $term_ids as $term_id ) {
								$term_id = (int) $term_id;
								if ( 'category' === $taxonomy && $term_id === $default_cat ) {
									continue;
								}
								wp_delete_term( $term_id, $taxonomy );
							}
						}
					}

					require_once ABSPATH . 'wp-admin/includes/user.php';
					$user_ids = get_users(
						array(
							'role__not_in' => array( 'administrator' ),
							'fields'       => 'ID',
						)
					);
					foreach ( $user_ids as $user_id ) {
						wp_delete_user( (int) $user_id );
					}

					wp_cache_flush();

					return new \WP_REST_Response( array( 'reset' => true ) );
				},
			)
		);
	}
);
