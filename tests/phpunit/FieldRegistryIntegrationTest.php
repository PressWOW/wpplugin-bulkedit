<?php
/**
 * Field registry integration tests.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Services\Field_Registry;
use WP_UnitTestCase;

final class FieldRegistryIntegrationTest extends WP_UnitTestCase {
	private Field_Registry $registry;

	public function set_up(): void {
		parent::set_up();

		$this->registry = new Field_Registry();
	}

	public function tear_down(): void {
		if ( taxonomy_exists( 'pwbulk_hidden_tax' ) ) {
			unregister_taxonomy( 'pwbulk_hidden_tax' );
		}

		parent::tear_down();
	}

	public function test_default_post_fields_visible_taxonomies_and_fse_exclusions(): void {
		$keys = array_column( $this->registry->get_fields( 'post' ), 'key' );

		foreach ( array( 'post_title', 'post_excerpt', 'post_status', 'category', 'post_tag' ) as $expected_key ) {
			self::assertContains( $expected_key, $keys );
		}

		$category = $this->registry->get_field( 'post', 'category', 'taxonomy' );
		self::assertIsArray( $category );
		self::assertSame( 'taxonomy_hierarchical', $category['type'] );
		self::assertTrue( $category['default'] );

		$supported = Field_Registry::get_supported_post_type_names();
		foreach ( array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_font_family', 'wp_font_face' ) as $excluded ) {
			self::assertArrayNotHasKey( $excluded, $supported );
			self::assertFalse( Field_Registry::is_supported_post_type( $excluded ) );
		}
	}

	public function test_custom_field_filter_supports_post_type_scoping(): void {
		$filter = static function ( array $fields, string $post_type ): array {
			$fields[] = array(
				'name'       => 'Only Posts',
				'key'        => '_only_posts',
				'type'       => 'text',
				'field_type' => 'meta',
				'default'    => true,
				'post_types' => array( 'post' ),
			);
			$fields[] = array(
				'name'               => 'Not Pages',
				'key'                => '_not_pages',
				'type'               => 'text',
				'field_type'         => 'meta',
				'default'            => true,
				'exclude_post_types' => array( 'page' ),
			);
			$fields[] = array(
				'name'               => 'Allowlist Wins',
				'key'                => '_allowlist_wins',
				'type'               => 'text',
				'field_type'         => 'meta',
				'default'            => true,
				'post_types'         => array( 'post' ),
				'exclude_post_types' => array( 'post' ),
			);
			$fields[] = array(
				'name'       => 'Current Type',
				'key'        => '_current_type',
				'type'       => 'text',
				'field_type' => 'meta',
				'default'    => 'post' === $post_type,
			);

			return $fields;
		};

		add_filter( 'pwbulk_register_fields', $filter, 10, 2 );

		try {
			$post_keys = array_column( $this->registry->get_fields( 'post' ), 'key' );
			$page_keys = array_column( $this->registry->get_fields( 'page' ), 'key' );

			self::assertContains( '_only_posts', $post_keys );
			self::assertContains( '_not_pages', $post_keys );
			self::assertContains( '_allowlist_wins', $post_keys );
			self::assertContains( '_current_type', $post_keys );
			self::assertNotContains( '_only_posts', $page_keys );
			self::assertNotContains( '_not_pages', $page_keys );
			self::assertNotContains( '_allowlist_wins', $page_keys );
			self::assertContains( '_current_type', $page_keys );
		} finally {
			remove_filter( 'pwbulk_register_fields', $filter, 10 );
		}
	}

	public function test_attachment_fields_are_registered_without_hidden_taxonomies(): void {
		register_taxonomy(
			'pwbulk_hidden_tax',
			'post',
			array(
				'label'   => 'Hidden Taxonomy',
				'show_ui' => false,
			)
		);

		$post_keys       = array_column( $this->registry->get_fields( 'post' ), 'key' );
		$attachment_keys = array_column( $this->registry->get_fields( 'attachment' ), 'key' );

		self::assertNotContains( 'pwbulk_hidden_tax', $post_keys );
		foreach ( array( '_thumbnail', '_wp_attachment_image_alt', 'post_excerpt', 'post_content', 'post_title', 'post_date', 'post_name' ) as $expected ) {
			self::assertContains( $expected, $attachment_keys );
		}
		self::assertNull( $this->registry->get_field( 'post', '_thumbnail', 'display' ) );
	}

	public function test_custom_field_filter_preserves_presswow_ai_metadata_keys(): void {
		$filter = static function ( array $fields ): array {
			$fields[] = array(
				'name'           => 'AI Summary',
				'key'            => '_pwbulk_ai_summary',
				'type'           => 'textarea',
				'field_type'     => 'meta',
				'default'        => false,
				'ai'             => true,
				'ai_prompt'      => 'Write a short summary.',
				'ai_prompt_file' => '/plugins/my-plugin/prompts/summary.md',
				'ai_skills'      => array( 'brand-guidelines', 'seo-copy' ),
			);

			return $fields;
		};

		add_filter( 'pwbulk_register_fields', $filter );

		try {
			$field = $this->registry->get_field( 'post', '_pwbulk_ai_summary', 'meta' );
		} finally {
			remove_filter( 'pwbulk_register_fields', $filter );
		}

		self::assertIsArray( $field );
		self::assertTrue( $field['ai'] ?? false );
		self::assertSame( 'Write a short summary.', $field['ai_prompt'] ?? null );
		self::assertSame( '/plugins/my-plugin/prompts/summary.md', $field['ai_prompt_file'] ?? null );
		self::assertSame( array( 'brand-guidelines', 'seo-copy' ), $field['ai_skills'] ?? null );
	}
}
