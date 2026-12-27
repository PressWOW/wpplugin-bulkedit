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

	protected function setUp(): void {
		parent::setUp();

		$this->updater = new Post_Updater();
	}

	protected function tearDown(): void {
		wp_set_current_user( 0 );
		if ( taxonomy_exists( 'pwbulk_restricted_tax' ) ) {
			unregister_taxonomy( 'pwbulk_restricted_tax' );
		}
		if ( post_type_exists( 'pwbulk_book' ) ) {
			unregister_post_type( 'pwbulk_book' );
		}

		parent::tearDown();
	}

	public function test_updates_core_post_fields_with_sanitization_and_date_gmt_sync(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_title' => 'Before',
				'post_date'  => '2026-01-01 08:00:00',
			)
		);

		$title_result = $this->updater->update(
			$post_id,
			'post_title',
			'post_field',
			'<b>After</b>',
			array(
				'name'       => 'Title',
				'key'        => 'post_title',
				'type'       => 'text',
				'field_type' => 'post_field',
				'default'    => true,
			)
		);

		$date_result = $this->updater->update(
			$post_id,
			'post_date',
			'post_field',
			'2026-02-03T14:15',
			array(
				'name'       => 'Date',
				'key'        => 'post_date',
				'type'       => 'datetime',
				'field_type' => 'post_field',
				'default'    => true,
			)
		);

		$post = get_post( $post_id );

		self::assertTrue( $title_result );
		self::assertTrue( $date_result );
		self::assertNotNull( $post );
		self::assertSame( 'After', $post->post_title );
		self::assertSame( '2026-02-03 14:15:00', $post->post_date );
		self::assertNotSame( '0000-00-00 00:00:00', $post->post_date_gmt );
	}

	public function test_blocks_invalid_select_options_and_validation_errors(): void {
		$post_id = self::factory()->post->create();

		$invalid_option = $this->updater->update(
			$post_id,
			'post_status',
			'post_field',
			'future',
			array(
				'name'       => 'Status',
				'key'        => 'post_status',
				'type'       => 'select',
				'field_type' => 'post_field',
				'default'    => false,
				'options'    => array(
					'publish' => 'Published',
					'draft'   => 'Draft',
				),
			)
		);

		$validation_error = $this->updater->update(
			$post_id,
			'_price',
			'meta',
			'-1',
			array(
				'name'       => 'Price',
				'key'        => '_price',
				'type'       => 'number',
				'field_type' => 'meta',
				'default'    => true,
				'validate'   => static fn(): WP_Error => new WP_Error( 'invalid_price', 'Price is invalid.', array( 'status' => 400 ) ),
			)
		);

		self::assertWPError( $invalid_option );
		self::assertSame( 'invalid_option', $invalid_option->get_error_code() );
		self::assertWPError( $validation_error );
		self::assertSame( 'invalid_price', $validation_error->get_error_code() );
		self::assertSame( '', get_post_meta( $post_id, '_price', true ) );
	}

	public function test_updates_meta_multi_select_and_taxonomies(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$post_id     = self::factory()->post->create();
		$category_id = self::factory()->category->create( array( 'name' => 'Bulk Terms' ) );

		update_post_meta( $post_id, '_channels', array( 'newsletter' ) );

		$set_meta = $this->updater->update(
			$post_id,
			'_channels',
			'meta',
			array( 'search', 'search', ' social ' ),
			array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => true,
			),
			'set'
		);

		$add_meta = $this->updater->update(
			$post_id,
			'_channels',
			'meta',
			array( 'newsletter' ),
			array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => true,
			),
			'add'
		);

		$taxonomy = $this->updater->update(
			$post_id,
			'category',
			'taxonomy',
			array( $category_id ),
			array(
				'name'       => 'Categories',
				'key'        => 'category',
				'type'       => 'taxonomy_hierarchical',
				'field_type' => 'taxonomy',
				'default'    => true,
			)
		);

		self::assertTrue( $set_meta );
		self::assertTrue( $add_meta );
		self::assertSame( array( 'search', 'social', 'newsletter' ), get_post_meta( $post_id, '_channels', true ) );
		self::assertTrue( $taxonomy );
		self::assertSame( array( $category_id ), wp_get_post_categories( $post_id ) );
	}

	public function test_rejects_invalid_field_types_post_fields_dates_authors_and_multi_select_payloads(): void {
		$post_id = self::factory()->post->create();
		$author  = self::factory()->user->create( array( 'role' => 'author' ) );

		wp_set_current_user( $author );

		$author_result = $this->updater->update(
			$post_id,
			'post_author',
			'post_field',
			$author,
			array(
				'name'       => 'Author',
				'key'        => 'post_author',
				'type'       => 'select',
				'field_type' => 'post_field',
				'default'    => false,
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$invalid_author = $this->updater->update(
			$post_id,
			'post_author',
			'post_field',
			999999,
			array(
				'name'       => 'Author',
				'key'        => 'post_author',
				'type'       => 'select',
				'field_type' => 'post_field',
				'default'    => false,
			)
		);

		$invalid_field_type = $this->updater->update(
			$post_id,
			'post_title',
			'display',
			'Nope',
			array(
				'name'       => 'Title',
				'key'        => 'post_title',
				'type'       => 'text',
				'field_type' => 'post_field',
				'default'    => true,
			)
		);

		$invalid_post_field = $this->updater->update(
			$post_id,
			'post_password',
			'post_field',
			'secret',
			array(
				'name'       => 'Password',
				'key'        => 'post_password',
				'type'       => 'text',
				'field_type' => 'post_field',
				'default'    => false,
			)
		);

		$invalid_date = $this->updater->update(
			$post_id,
			'post_date',
			'post_field',
			'2026-99-99T99:99',
			array(
				'name'       => 'Date',
				'key'        => 'post_date',
				'type'       => 'datetime',
				'field_type' => 'post_field',
				'default'    => true,
			)
		);

		$invalid_multi_select_value = $this->updater->update(
			$post_id,
			'_channels',
			'meta',
			'newsletter',
			array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => true,
			)
		);

		$invalid_multi_select_operation = $this->updater->update(
			$post_id,
			'_channels',
			'meta',
			array( 'newsletter' ),
			array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => true,
			),
			'replace'
		);

		self::assertWPError( $author_result );
		self::assertSame( 'forbidden', $author_result->get_error_code() );
		self::assertWPError( $invalid_author );
		self::assertSame( 'invalid_author', $invalid_author->get_error_code() );
		self::assertWPError( $invalid_field_type );
		self::assertSame( 'invalid_field_type', $invalid_field_type->get_error_code() );
		self::assertWPError( $invalid_post_field );
		self::assertSame( 'invalid_post_field', $invalid_post_field->get_error_code() );
		self::assertWPError( $invalid_date );
		self::assertSame( 'invalid_date', $invalid_date->get_error_code() );
		self::assertWPError( $invalid_multi_select_value );
		self::assertSame( 'invalid_multi_select_value', $invalid_multi_select_value->get_error_code() );
		self::assertWPError( $invalid_multi_select_operation );
		self::assertSame( 'invalid_multi_select_operation', $invalid_multi_select_operation->get_error_code() );
	}

	public function test_sanitizes_scalar_meta_values_and_removes_multi_select_entries(): void {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, '_channels', array( 'newsletter', 'social', 'search' ) );

		$textarea = $this->updater->update(
			$post_id,
			'_notes',
			'meta',
			"<b>Line</b>\n<script>alert(1)</script>",
			array(
				'name'       => 'Notes',
				'key'        => '_notes',
				'type'       => 'textarea',
				'field_type' => 'meta',
				'default'    => true,
			)
		);

		$number = $this->updater->update(
			$post_id,
			'_score',
			'meta',
			'42.5',
			array(
				'name'       => 'Score',
				'key'        => '_score',
				'type'       => 'number',
				'field_type' => 'meta',
				'default'    => true,
			)
		);

		$checkbox = $this->updater->update(
			$post_id,
			'_featured',
			'meta',
			'0',
			array(
				'name'       => 'Featured',
				'key'        => '_featured',
				'type'       => 'checkbox',
				'field_type' => 'meta',
				'default'    => true,
			)
		);

		$url = $this->updater->update(
			$post_id,
			'_source',
			'meta',
			'https://example.com/?a=<b>',
			array(
				'name'       => 'Source',
				'key'        => '_source',
				'type'       => 'url',
				'field_type' => 'meta',
				'default'    => true,
			)
		);

		$email = $this->updater->update(
			$post_id,
			'_contact',
			'meta',
			'Name <editor@example.com>',
			array(
				'name'       => 'Contact',
				'key'        => '_contact',
				'type'       => 'email',
				'field_type' => 'meta',
				'default'    => true,
			)
		);

		$remove = $this->updater->update(
			$post_id,
			'_channels',
			'meta',
			array( 'social' ),
			array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => true,
			),
			'remove'
		);

		self::assertTrue( $textarea );
		self::assertStringContainsString( 'Line', (string) get_post_meta( $post_id, '_notes', true ) );
		self::assertStringNotContainsString( '<script>', (string) get_post_meta( $post_id, '_notes', true ) );
		self::assertTrue( $number );
		self::assertSame( '42.5', get_post_meta( $post_id, '_score', true ) );
		self::assertTrue( $checkbox );
		self::assertSame( '', get_post_meta( $post_id, '_featured', true ) );
		self::assertTrue( $url );
		self::assertSame( 'https://example.com/?a=b', get_post_meta( $post_id, '_source', true ) );
		self::assertTrue( $email );
		self::assertSame( 'Nameeditor@example.com', get_post_meta( $post_id, '_contact', true ) );
		self::assertTrue( $remove );
		self::assertSame( array( 'newsletter', 'search' ), get_post_meta( $post_id, '_channels', true ) );
	}

	public function test_updates_flat_taxonomy_from_comma_separated_names(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$post_id = self::factory()->post->create();

		$result = $this->updater->update(
			$post_id,
			'post_tag',
			'taxonomy',
			'Alpha, <b>Beta</b>, Alpha',
			array(
				'name'       => 'Tags',
				'key'        => 'post_tag',
				'type'       => 'taxonomy_flat',
				'field_type' => 'taxonomy',
				'default'    => true,
			)
		);

		$tags = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'names' ) );

		self::assertTrue( $result );
		self::assertContains( 'Alpha', $tags );
		self::assertContains( 'Beta', $tags );
	}

	public function test_enforces_post_type_publish_posts_capability_on_post_status(): void {
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$post_id     = self::factory()->post->create(
			array(
				'post_author' => $contributor,
				'post_status' => 'draft',
			)
		);

		$status_field = array(
			'name'       => 'Status',
			'key'        => 'post_status',
			'type'       => 'select',
			'field_type' => 'post_field',
			'default'    => false,
			'options'    => array(
				'publish' => 'Published',
				'draft'   => 'Draft',
				'pending' => 'Pending',
				'private' => 'Private',
			),
		);

		wp_set_current_user( $contributor );

		$pending_result = $this->updater->update( $post_id, 'post_status', 'post_field', 'pending', $status_field );
		$publish_result = $this->updater->update( $post_id, 'post_status', 'post_field', 'publish', $status_field );
		$private_result = $this->updater->update( $post_id, 'post_status', 'post_field', 'private', $status_field );

		self::assertTrue( $pending_result );
		self::assertWPError( $publish_result );
		self::assertSame( 'forbidden', $publish_result->get_error_code() );
		self::assertWPError( $private_result );
		self::assertSame( 'forbidden', $private_result->get_error_code() );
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

		$book_id = self::factory()->post->create(
			array(
				'post_type'   => 'pwbulk_book',
				'post_author' => $book_editor,
				'post_status' => 'draft',
			)
		);

		wp_set_current_user( $book_editor );

		$book_publish = $this->updater->update( $book_id, 'post_status', 'post_field', 'publish', $status_field );

		self::assertWPError( $book_publish );
		self::assertSame( 'forbidden', $book_publish->get_error_code() );
		self::assertSame( 'draft', get_post_status( $book_id ) );
	}

	public function test_enforces_post_type_edit_others_posts_capability_on_post_author(): void {
		$user_id   = self::factory()->user->create( array( 'role' => 'author' ) );
		$target_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$user      = get_userdata( $user_id );
		self::assertNotFalse( $user );

		// Grant edit_others_posts (for posts) and edit_pages/edit_published_pages,
		// but intentionally omit edit_others_pages.
		$user->add_cap( 'edit_others_posts' );
		$user->add_cap( 'edit_pages' );
		$user->add_cap( 'edit_published_pages' );

		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_author' => $user_id,
				'post_status' => 'draft',
			)
		);

		wp_set_current_user( $user_id );

		$result = $this->updater->update(
			$page_id,
			'post_author',
			'post_field',
			$target_id,
			array(
				'name'       => 'Author',
				'key'        => 'post_author',
				'type'       => 'select',
				'field_type' => 'post_field',
				'default'    => false,
			)
		);

		self::assertWPError( $result );
		self::assertSame( 'forbidden', $result->get_error_code() );
		self::assertSame( $user_id, (int) get_post( $page_id )->post_author );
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
				'capabilities' => array(
					'assign_terms' => 'manage_options',
				),
			)
		);

		wp_set_current_user( $subscriber );
		$cat_denied = $this->updater->update(
			$post_id,
			'category',
			'taxonomy',
			array( $cat_id ),
			array(
				'name'       => 'Categories',
				'key'        => 'category',
				'type'       => 'taxonomy_hierarchical',
				'field_type' => 'taxonomy',
				'default'    => true,
			)
		);

		wp_set_current_user( $editor );
		$restricted_denied = $this->updater->update(
			$post_id,
			'pwbulk_restricted_tax',
			'taxonomy',
			'vip',
			array(
				'name'       => 'Restricted Tax',
				'key'        => 'pwbulk_restricted_tax',
				'type'       => 'taxonomy_flat',
				'field_type' => 'taxonomy',
				'default'    => false,
			)
		);

		wp_set_current_user( $admin );
		$restricted_allowed = $this->updater->update(
			$post_id,
			'pwbulk_restricted_tax',
			'taxonomy',
			'vip',
			array(
				'name'       => 'Restricted Tax',
				'key'        => 'pwbulk_restricted_tax',
				'type'       => 'taxonomy_flat',
				'field_type' => 'taxonomy',
				'default'    => false,
			)
		);

		self::assertWPError( $cat_denied );
		self::assertSame( 'forbidden', $cat_denied->get_error_code() );
		self::assertWPError( $restricted_denied );
		self::assertSame( 'forbidden', $restricted_denied->get_error_code() );
		self::assertTrue( $restricted_allowed );
	}

	public function test_enforces_options_and_operations_allowlists_on_meta_select_fields(): void {
		$post_id = self::factory()->post->create();

		$select_def = array(
			'name'       => 'Intent',
			'key'        => '_intent',
			'type'       => 'select',
			'field_type' => 'meta',
			'default'    => false,
			'options'    => array(
				'learn' => 'Learn',
				'buy'   => 'Buy',
			),
		);

		$invalid_select = $this->updater->update( $post_id, '_intent', 'meta', 'steal', $select_def );
		$valid_select   = $this->updater->update( $post_id, '_intent', 'meta', 'buy', $select_def );

		$multi_def = array(
			'name'       => 'Channels',
			'key'        => '_channels',
			'type'       => 'multi_select',
			'field_type' => 'meta',
			'default'    => false,
			'operations' => array( 'set', 'add' ),
			'options'    => array(
				'newsletter' => 'Newsletter',
				'social'     => 'Social',
			),
		);

		$invalid_multi_option    = $this->updater->update( $post_id, '_channels', 'meta', array( 'unknown' ), $multi_def, 'set' );
		$disallowed_operation    = $this->updater->update( $post_id, '_channels', 'meta', array( 'newsletter' ), $multi_def, 'remove' );
		$allowed_multi_operation = $this->updater->update( $post_id, '_channels', 'meta', array( 'social' ), $multi_def, 'add' );

		self::assertWPError( $invalid_select );
		self::assertSame( 'invalid_option', $invalid_select->get_error_code() );
		self::assertTrue( $valid_select );
		self::assertSame( 'buy', get_post_meta( $post_id, '_intent', true ) );

		self::assertWPError( $invalid_multi_option );
		self::assertSame( 'invalid_option', $invalid_multi_option->get_error_code() );
		self::assertWPError( $disallowed_operation );
		self::assertSame( 'invalid_multi_select_operation', $disallowed_operation->get_error_code() );
		self::assertTrue( $allowed_multi_operation );
		self::assertSame( array( 'social' ), get_post_meta( $post_id, '_channels', true ) );
	}

	public function test_rejects_empty_post_date_and_array_payloads_on_scalar_fields(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$post_id = self::factory()->post->create(
			array(
				'post_title' => 'Original Title',
				'post_date'  => '2026-01-15 10:00:00',
			)
		);

		$empty_date = $this->updater->update(
			$post_id,
			'post_date',
			'post_field',
			'',
			array(
				'name'       => 'Date',
				'key'        => 'post_date',
				'type'       => 'datetime',
				'field_type' => 'post_field',
				'default'    => true,
			)
		);

		$whitespace_date = $this->updater->update(
			$post_id,
			'post_date',
			'post_field',
			'   ',
			array(
				'name'       => 'Date',
				'key'        => 'post_date',
				'type'       => 'datetime',
				'field_type' => 'post_field',
				'default'    => true,
			)
		);

		$array_on_post_title = $this->updater->update(
			$post_id,
			'post_title',
			'post_field',
			array( 'unexpected' ),
			array(
				'name'       => 'Title',
				'key'        => 'post_title',
				'type'       => 'text',
				'field_type' => 'post_field',
				'default'    => true,
			)
		);

		$array_on_scalar_meta = $this->updater->update(
			$post_id,
			'_notes',
			'meta',
			array( 'unexpected' ),
			array(
				'name'       => 'Notes',
				'key'        => '_notes',
				'type'       => 'text',
				'field_type' => 'meta',
				'default'    => false,
			)
		);

		$array_on_flat_tax = $this->updater->update(
			$post_id,
			'post_tag',
			'taxonomy',
			array( 'alpha' ),
			array(
				'name'       => 'Tags',
				'key'        => 'post_tag',
				'type'       => 'taxonomy_flat',
				'field_type' => 'taxonomy',
				'default'    => true,
			)
		);

		$nested_on_hierarchical_tax = $this->updater->update(
			$post_id,
			'category',
			'taxonomy',
			array( array( 1 ) ),
			array(
				'name'       => 'Categories',
				'key'        => 'category',
				'type'       => 'taxonomy_hierarchical',
				'field_type' => 'taxonomy',
				'default'    => true,
			)
		);

		$nested_on_multi_select = $this->updater->update(
			$post_id,
			'_channels',
			'meta',
			array( array( 'newsletter' ) ),
			array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => false,
			)
		);

		self::assertWPError( $empty_date );
		self::assertSame( 'invalid_date', $empty_date->get_error_code() );
		self::assertWPError( $whitespace_date );
		self::assertSame( 'invalid_date', $whitespace_date->get_error_code() );
		self::assertSame( '2026-01-15 10:00:00', get_post( $post_id )->post_date );

		self::assertWPError( $array_on_post_title );
		self::assertSame( 'invalid_value', $array_on_post_title->get_error_code() );
		self::assertSame( 'Original Title', get_post( $post_id )->post_title );

		self::assertWPError( $array_on_scalar_meta );
		self::assertSame( 'invalid_value', $array_on_scalar_meta->get_error_code() );
		self::assertWPError( $array_on_flat_tax );
		self::assertSame( 'invalid_value', $array_on_flat_tax->get_error_code() );
		self::assertWPError( $nested_on_hierarchical_tax );
		self::assertSame( 'invalid_value', $nested_on_hierarchical_tax->get_error_code() );
		self::assertWPError( $nested_on_multi_select );
		self::assertSame( 'invalid_multi_select_value', $nested_on_multi_select->get_error_code() );
	}
}
