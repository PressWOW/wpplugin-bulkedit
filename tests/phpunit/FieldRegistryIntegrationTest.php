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

	protected function setUp(): void {
		parent::setUp();

		$this->registry = new Field_Registry();
	}

	public function test_default_post_fields_and_visible_taxonomies_are_registered(): void {
		$category_id = self::factory()->category->create(
			array(
				'name' => 'Bulk Category',
				'slug' => 'bulk-category',
			)
		);
		self::assertIsInt( $category_id );

		$fields = $this->registry->get_fields( 'post' );
		$keys   = array_column( $fields, 'key' );

		self::assertContains( 'post_title', $keys );
		self::assertContains( 'post_excerpt', $keys );
		self::assertContains( 'post_status', $keys );
		self::assertContains( 'category', $keys );
		self::assertContains( 'post_tag', $keys );

		$category = $this->registry->get_field( 'post', 'category', 'taxonomy' );

		self::assertIsArray( $category );
		self::assertSame( 'taxonomy_hierarchical', $category['type'] );
		self::assertTrue( $category['default'] );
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
			self::assertContains( '_current_type', $post_keys );
			self::assertNotContains( '_only_posts', $page_keys );
			self::assertNotContains( '_not_pages', $page_keys );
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
		$attachment      = $this->registry->get_fields( 'attachment' );
		$attachment_keys = array_column( $attachment, 'key' );

		self::assertNotContains( 'pwbulk_hidden_tax', $post_keys );
		self::assertContains( '_thumbnail', $attachment_keys );
		self::assertContains( '_wp_attachment_image_alt', $attachment_keys );
		self::assertContains( 'post_excerpt', $attachment_keys );
		self::assertContains( 'post_content', $attachment_keys );
		self::assertContains( 'post_title', $attachment_keys );
		self::assertContains( 'post_date', $attachment_keys );
		self::assertContains( 'post_name', $attachment_keys );
		self::assertNull( $this->registry->get_field( 'post', '_thumbnail', 'display' ) );
	}
}
