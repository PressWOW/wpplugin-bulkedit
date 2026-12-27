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
	}
);
