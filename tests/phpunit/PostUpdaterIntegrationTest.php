<?php
/**
 * Post updater integration tests.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Services\Post_Updater;
use WP_Error;
use WP_UnitTestCase;

final class PostUpdaterIntegrationTest extends WP_UnitTestCase {
	private Post_Updater $updater;

	public function set_up(): void {
		parent::set_up();

		$this->updater = new Post_Updater();
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		if ( taxonomy_exists( 'pwbulk_restricted_tax' ) ) {
			unregister_taxonomy( 'pwbulk_restricted_tax' );
		}
		if ( post_type_exists( 'pwbulk_book' ) ) {
			unregister_post_type( 'pwbulk_book' );
		}

		parent::tear_down();
	}

	/**
	 * Build a minimal field definition for updater tests.
	 *
	 * @param array<string, mixed> $extra Extra field attributes.
	 * @return array<string, mixed>
	 */
	private function field( string $key, string $type, string $field_type = 'meta', array $extra = array() ): array {
		return array_merge(
			array(
				'name'       => $key,
				'key'        => $key,
				'type'       => $type,
				'field_type' => $field_type,
				'default'    => true,
			),
			$extra
		);
	}

	public function test_updates_core_post_fields_with_sanitization_and_date_gmt_sync(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_title' => 'Before',
				'post_date'  => '2026-01-01 08:00:00',
			)
		);

		self::assertTrue( $this->updater->update( $post_id, 'post_title', 'post_field', '<b>After</b>', $this->field( 'post_title', 'text', 'post_field' ) ) );
		self::assertTrue( $this->updater->update( $post_id, 'post_content', 'post_field', 'Updated body', $this->field( 'post_content', 'textarea', 'post_field' ) ) );
		self::assertTrue( $this->updater->update( $post_id, 'post_date', 'post_field', '2026-02-03T14:15', $this->field( 'post_date', 'datetime', 'post_field' ) ) );

		$post = get_post( $post_id );
		self::assertNotNull( $post );
		self::assertSame( 'After', $post->post_title );
		self::assertSame( 'Updated body', $post->post_content );
		self::assertSame( '2026-02-03 14:15:00', $post->post_date );
		self::assertNotSame( '0000-00-00 00:00:00', $post->post_date_gmt );
	}

	public function test_preserves_backslashes_via_wp_slash_across_post_scalar_meta_and_multi_select(): void {
		$post_id      = self::factory()->post->create();
		$title_value  = 'Path C:\Users\steffi\docs and a\\b';
		$excerpt_val  = 'Regex \d+\s+\\1';
		$text_meta    = 'C:\Program Files\PressWOW';
		$textarea_val = "Line 1 \\n literal\nC:\\temp\\file";
		$multi_values = array( 'a\b', 'c\\d' );

		self::assertTrue( $this->updater->update( $post_id, 'post_title', 'post_field', $title_value, $this->field( 'post_title', 'text', 'post_field' ) ) );
		self::assertTrue( $this->updater->update( $post_id, 'post_excerpt', 'post_field', $excerpt_val, $this->field( 'post_excerpt', 'textarea', 'post_field' ) ) );
		self::assertTrue( $this->updater->update( $post_id, '_path_meta', 'meta', $text_meta, $this->field( '_path_meta', 'text' ) ) );
		self::assertTrue( $this->updater->update( $post_id, '_notes_meta', 'meta', $textarea_val, $this->field( '_notes_meta', 'textarea' ) ) );
		self::assertTrue( $this->updater->update( $post_id, '_slash_multi', 'meta', $multi_values, $this->field( '_slash_multi', 'multi_select', 'meta', array( 'operations' => array( 'set', 'add' ) ) ), 'set' ) );
		self::assertTrue( $this->updater->update( $post_id, '_slash_multi', 'meta', array( 'e\f' ), $this->field( '_slash_multi', 'multi_select', 'meta', array( 'operations' => array( 'set', 'add' ) ) ), 'add' ) );

		$post = get_post( $post_id );
		self::assertNotNull( $post );
		self::assertSame( $title_value, $post->post_title );
		self::assertSame( $excerpt_val, $post->post_excerpt );
		self::assertSame( $text_meta, get_post_meta( $post_id, '_path_meta', true ) );
		self::assertSame( $textarea_val, get_post_meta( $post_id, '_notes_meta', true ) );
		self::assertSame( array( 'a\b', 'c\\d', 'e\f' ), get_post_meta( $post_id, '_slash_multi', true ) );
	}

	public function test_multi_select_defaults_to_set_only_when_operations_omitted(): void {
		$post_id = self::factory()->post->create();
		$def     = $this->field(
			'_channels',
			'multi_select',
			'meta',
			array(
				'options' => array(
					'newsletter' => 'Newsletter',
					'social'     => 'Social',
				),
			)
		);

		self::assertTrue( $this->updater->update( $post_id, '_channels', 'meta', array( 'newsletter' ), $def, 'set' ) );
		self::assertSame( array( 'newsletter' ), get_post_meta( $post_id, '_channels', true ) );

		$add_error    = $this->updater->update( $post_id, '_channels', 'meta', array( 'social' ), $def, 'add' );
		$remove_error = $this->updater->update( $post_id, '_channels', 'meta', array( 'newsletter' ), $def, 'remove' );

		self::assertWPError( $add_error );
		self::assertSame( 'invalid_multi_select_operation', $add_error->get_error_code() );
		self::assertWPError( $remove_error );
		self::assertSame( 'invalid_multi_select_operation', $remove_error->get_error_code() );
		self::assertSame( array( 'newsletter' ), get_post_meta( $post_id, '_channels', true ) );
	}

	public function test_updates_meta_multi_select_taxonomies_and_sanitizes_scalars(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$post_id     = self::factory()->post->create();
		$category_id = self::factory()->category->create( array( 'name' => 'Bulk Terms' ) );
		$multi_def   = $this->field( '_channels', 'multi_select', 'meta', array( 'operations' => array( 'set', 'add', 'remove' ) ) );

		self::assertTrue( $this->updater->update( $post_id, '_channels', 'meta', array( 'search', 'search', ' social ' ), $multi_def, 'set' ) );
		self::assertTrue( $this->updater->update( $post_id, '_channels', 'meta', array( 'newsletter' ), $multi_def, 'add' ) );
		self::assertTrue( $this->updater->update( $post_id, '_channels', 'meta', array( 'social' ), $multi_def, 'remove' ) );
		self::assertSame( array( 'search', 'newsletter' ), get_post_meta( $post_id, '_channels', true ) );

		self::assertTrue( $this->updater->update( $post_id, 'category', 'taxonomy', array( $category_id ), $this->field( 'category', 'taxonomy_hierarchical', 'taxonomy' ) ) );
		self::assertSame( array( $category_id ), wp_get_post_categories( $post_id ) );

		self::assertTrue( $this->updater->update( $post_id, 'post_tag', 'taxonomy', 'Alpha, <b>Beta</b>, Alpha', $this->field( 'post_tag', 'taxonomy_flat', 'taxonomy' ) ) );
		$tags = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'names' ) );
		self::assertContains( 'Alpha', $tags );
		self::assertContains( 'Beta', $tags );

		self::assertTrue( $this->updater->update( $post_id, '_notes', 'meta', "<b>Line</b>\n<script>alert(1)</script>", $this->field( '_notes', 'textarea' ) ) );
		self::assertStringContainsString( 'Line', (string) get_post_meta( $post_id, '_notes', true ) );
		self::assertStringNotContainsString( '<script>', (string) get_post_meta( $post_id, '_notes', true ) );

		self::assertTrue( $this->updater->update( $post_id, '_score', 'meta', '42.5', $this->field( '_score', 'number' ) ) );
		self::assertSame( '42.5', get_post_meta( $post_id, '_score', true ) );

		self::assertTrue( $this->updater->update( $post_id, '_featured', 'meta', '1', $this->field( '_featured', 'checkbox' ) ) );
		self::assertSame( '1', get_post_meta( $post_id, '_featured', true ) );
		self::assertTrue( $this->updater->update( $post_id, '_featured', 'meta', '0', $this->field( '_featured', 'checkbox' ) ) );
		self::assertSame( '', get_post_meta( $post_id, '_featured', true ) );

		self::assertTrue( $this->updater->update( $post_id, '_source', 'meta', 'https://example.com/?a=<b>', $this->field( '_source', 'url' ) ) );
		self::assertSame( 'https://example.com/?a=b', get_post_meta( $post_id, '_source', true ) );

		self::assertTrue( $this->updater->update( $post_id, '_contact', 'meta', 'Name <editor@example.com>', $this->field( '_contact', 'email' ) ) );
		self::assertSame( 'Nameeditor@example.com', get_post_meta( $post_id, '_contact', true ) );
	}

	/**
	 * @dataProvider provide_invalid_updates
	 *
	 * @param array<string, mixed> $extra Field definition overrides.
	 */
	public function test_rejects_invalid_payloads_options_and_operations(
		string $field_key,
		string $type,
		string $field_type,
		mixed $value,
		string $expected_code,
		string $operation = 'set',
		array $extra = array()
	): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = self::factory()->post->create(
			array(
				'post_title' => 'Original Title',
				'post_date'  => '2026-01-15 10:00:00',
			)
		);

		$result = $this->updater->update( $post_id, $field_key, $field_type, $value, $this->field( $field_key, $type, $field_type, $extra ), $operation );

		self::assertWPError( $result );
		self::assertSame( $expected_code, $result->get_error_code() );
		self::assertSame( 'Original Title', get_post( $post_id )->post_title );
		self::assertSame( '2026-01-15 10:00:00', get_post( $post_id )->post_date );
	}

	/**
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_invalid_updates(): array {
		return array(
			'invalid field_type'            => array( 'post_title', 'text', 'display', 'Nope', 'invalid_field_type' ),
			'disallowed post_field'         => array( 'post_password', 'text', 'post_field', 'secret', 'invalid_post_field' ),
			'invalid select option on post' => array( 'post_status', 'select', 'post_field', 'future', 'invalid_option', 'set', array( 'options' => array( 'publish' => 'Pub', 'draft' => 'Draft' ) ) ),
			'invalid author id'             => array( 'post_author', 'select', 'post_field', 999999, 'invalid_author' ),
			'malformed post_date'           => array( 'post_date', 'datetime', 'post_field', '2026-99-99T99:99', 'invalid_date' ),
			'empty post_date'               => array( 'post_date', 'datetime', 'post_field', '', 'invalid_date' ),
			'whitespace post_date'          => array( 'post_date', 'datetime', 'post_field', '   ', 'invalid_date' ),
			'array on post_title'           => array( 'post_title', 'text', 'post_field', array( 'bad' ), 'invalid_value' ),
			'array on scalar meta'          => array( '_notes', 'text', 'meta', array( 'bad' ), 'invalid_value' ),
			'array on flat taxonomy'        => array( 'post_tag', 'taxonomy_flat', 'taxonomy', array( 'alpha' ), 'invalid_value' ),
			'nested hierarchical taxonomy'  => array( 'category', 'taxonomy_hierarchical', 'taxonomy', array( array( 1 ) ), 'invalid_value' ),
			'non-array multi_select'        => array( '_channels', 'multi_select', 'meta', 'newsletter', 'invalid_multi_select_value' ),
			'nested multi_select'           => array( '_channels', 'multi_select', 'meta', array( array( 'newsletter' ) ), 'invalid_multi_select_value' ),
			'unknown multi_select op'       => array( '_channels', 'multi_select', 'meta', array( 'newsletter' ), 'invalid_multi_select_operation', 'replace' ),
			'disallowed multi_select op'    => array( '_channels', 'multi_select', 'meta', array( 'newsletter' ), 'invalid_multi_select_operation', 'remove', array( 'operations' => array( 'set', 'add' ) ) ),
			'invalid meta select option'    => array( '_intent', 'select', 'meta', 'steal', 'invalid_option', 'set', array( 'options' => array( 'learn' => 'Learn', 'buy' => 'Buy' ) ) ),
			'invalid multi_select option'   => array( '_channels', 'multi_select', 'meta', array( 'unknown' ), 'invalid_option', 'set', array( 'options' => array( 'newsletter' => 'Newsletter' ) ) ),
		);
	}

	public function test_custom_validate_callback_receives_raw_args_blocks_errors_and_allows_valid_saves(): void {
		$post_id       = self::factory()->post->create();
		$received_args = array();
		$price_def     = $this->field(
			'_price',
			'number',
			'meta',
			array(
				'validate' => static function ( mixed $value, int $id, array $def ) use ( &$received_args ): true|WP_Error {
					$received_args[] = array( $value, $id, $def['key'] ?? '' );
					return is_numeric( $value ) && (float) $value >= 0
						? true
						: new WP_Error( 'invalid_price', 'Invalid.', array( 'status' => 400 ) );
				},
			)
		);

		$error = $this->updater->update( $post_id, '_price', 'meta', '-1', $price_def );
		self::assertWPError( $error );
		self::assertSame( 'invalid_price', $error->get_error_code() );
		self::assertSame( '', get_post_meta( $post_id, '_price', true ) );

		self::assertTrue( $this->updater->update( $post_id, '_price', 'meta', '19.5', $price_def ) );
		self::assertSame( '19.5', get_post_meta( $post_id, '_price', true ) );
		self::assertSame(
			array(
				array( '-1', $post_id, '_price' ),
				array( '19.5', $post_id, '_price' ),
			),
			$received_args
		);

		$select_def = $this->field( '_intent', 'select', 'meta', array( 'options' => array( 'learn' => 'Learn', 'buy' => 'Buy' ) ) );
		self::assertTrue( $this->updater->update( $post_id, '_intent', 'meta', 'buy', $select_def ) );
		self::assertSame( 'buy', get_post_meta( $post_id, '_intent', true ) );
	}

	public function test_enforces_post_type_publish_posts_capability_on_post_status(): void {
		$contributor  = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$post_id      = self::factory()->post->create( array( 'post_author' => $contributor, 'post_status' => 'draft' ) );
		$status_field = $this->field(
			'post_status',
			'select',
			'post_field',
			array( 'options' => array( 'publish' => 'Pub', 'draft' => 'Draft', 'pending' => 'Pending', 'private' => 'Private' ) )
		);

		wp_set_current_user( $contributor );
		self::assertTrue( $this->updater->update( $post_id, 'post_status', 'post_field', 'pending', $status_field ) );

		foreach ( array( 'publish', 'private' ) as $forbidden_status ) {
			$res = $this->updater->update( $post_id, 'post_status', 'post_field', $forbidden_status, $status_field );
			self::assertWPError( $res );
			self::assertSame( 'forbidden', $res->get_error_code() );
		}
		self::assertSame( 'pending', get_post_status( $post_id ) );

		register_post_type(
			'pwbulk_book',
			array(
				'label'           => 'Books',
				'public'          => true,
				'capability_type' => 'pwbulk_book',
				'map_meta_cap'    => true,
			)
		);

		$book_editor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$book_user   = get_userdata( $book_editor );
		self::assertNotFalse( $book_user );
		$book_user->add_cap( 'edit_pwbulk_books' );
		$book_user->add_cap( 'publish_posts' );

		$book_id = self::factory()->post->create( array( 'post_type' => 'pwbulk_book', 'post_author' => $book_editor, 'post_status' => 'draft' ) );
		wp_set_current_user( $book_editor );

		$book_publish = $this->updater->update( $book_id, 'post_status', 'post_field', 'publish', $status_field );
		self::assertWPError( $book_publish );
		self::assertSame( 'forbidden', $book_publish->get_error_code() );
		self::assertSame( 'draft', get_post_status( $book_id ) );
	}

	public function test_enforces_post_type_edit_others_posts_capability_on_post_author(): void {
		$author_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$target_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$post_id       = self::factory()->post->create();
		$author_field  = $this->field( 'post_author', 'select', 'post_field' );

		wp_set_current_user( $author_id );
		$post_denied = $this->updater->update( $post_id, 'post_author', 'post_field', $target_id, $author_field );
		self::assertWPError( $post_denied );
		self::assertSame( 'forbidden', $post_denied->get_error_code() );

		// Editor can reassign to another editable user, but cannot assign a subscriber lacking edit_posts.
		wp_set_current_user( $target_id );
		$sub_denied = $this->updater->update( $post_id, 'post_author', 'post_field', $subscriber_id, $author_field );
		self::assertWPError( $sub_denied );
		self::assertSame( 'invalid_author', $sub_denied->get_error_code() );

		self::assertTrue( $this->updater->update( $post_id, 'post_author', 'post_field', $author_id, $author_field ) );
		self::assertSame( $author_id, (int) get_post( $post_id )->post_author );

		// Grant edit_others_posts + edit_pages, but NOT edit_others_pages.
		$user = get_userdata( $author_id );
		self::assertNotFalse( $user );
		$user->add_cap( 'edit_others_posts' );
		$user->add_cap( 'edit_pages' );
		$user->add_cap( 'edit_published_pages' );

		$page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_author' => $author_id, 'post_status' => 'draft' ) );
		wp_set_current_user( $author_id );

		$page_denied = $this->updater->update( $page_id, 'post_author', 'post_field', $target_id, $author_field );
		self::assertWPError( $page_denied );
		self::assertSame( 'forbidden', $page_denied->get_error_code() );
		self::assertSame( $author_id, (int) get_post( $page_id )->post_author );
	}

	public function test_enforces_taxonomy_assign_terms_capability(): void {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$editor     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$admin      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$post_id    = self::factory()->post->create();
		$cat_id     = self::factory()->category->create( array( 'name' => 'Blocked Cat' ) );

		register_taxonomy(
			'pwbulk_restricted_tax',
			'post',
			array(
				'label'        => 'Restricted Tax',
				'show_ui'      => true,
				'hierarchical' => false,
				'capabilities' => array( 'assign_terms' => 'manage_options' ),
			)
		);

		wp_set_current_user( $subscriber );
		$cat_denied = $this->updater->update( $post_id, 'category', 'taxonomy', array( $cat_id ), $this->field( 'category', 'taxonomy_hierarchical', 'taxonomy' ) );
		self::assertWPError( $cat_denied );
		self::assertSame( 'forbidden', $cat_denied->get_error_code() );

		$restricted_field = $this->field( 'pwbulk_restricted_tax', 'taxonomy_flat', 'taxonomy' );

		wp_set_current_user( $editor );
		$restricted_denied = $this->updater->update( $post_id, 'pwbulk_restricted_tax', 'taxonomy', 'vip', $restricted_field );
		self::assertWPError( $restricted_denied );
		self::assertSame( 'forbidden', $restricted_denied->get_error_code() );

		wp_set_current_user( $admin );
		self::assertTrue( $this->updater->update( $post_id, 'pwbulk_restricted_tax', 'taxonomy', 'vip', $restricted_field ) );
	}
}
