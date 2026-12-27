<?php
/**
 * Shared multilingual provider behavior contract.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Admin\Editor_Query;
use PressWOW\BulkEdit\Plugin;
use PressWOW\BulkEdit\Services\Language_Source;
use WP_Query;
use WP_UnitTestCase;

abstract class ProviderBehaviorTestCase extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'tools_page_pwbulk-editor' );
		$this->configure_linked_provider();
	}

	protected function tearDown(): void {
		$this->reset_provider();
		wp_set_current_user( 0 );
		set_current_screen( 'front' );

		parent::tearDown();
	}

	final public function test_selected_language_returns_only_matching_records(): void {
		$english = $this->page( 'English', 'en' );
		$german  = $this->page( 'German', 'de' );

		$query = $this->query( 'de', '' );
		$ids   = wp_list_pluck( $query->posts, 'ID' );

		self::assertContains( $german, $ids );
		self::assertNotContains( $english, $ids );
		$this->assert_selected_query_context( $query, 'de' );
	}

	final public function test_authorized_all_languages_returns_every_linked_record(): void {
		$english = $this->page( 'English', 'en' );
		$german  = $this->page( 'German', 'de' );

		$query = $this->query( 'all', '' );

		self::assertSameSets( array( $english, $german ), wp_list_pluck( $query->posts, 'ID' ) );
	}

	final public function test_linked_parent_expands_to_translated_parent_records(): void {
		$english_parent = $this->page( 'English parent', 'en' );
		$german_parent  = $this->page( 'German parent', 'de' );
		$this->link_posts( $english_parent, $german_parent );

		$english_child = $this->page( 'English child', 'en', $english_parent );
		$german_child  = $this->page( 'German child', 'de', $german_parent );

		$query = $this->query( 'de', (string) $english_parent );
		$ids   = wp_list_pluck( $query->posts, 'ID' );

		self::assertContains( $german_child, $ids );
		self::assertNotContains( $english_child, $ids );
		self::assertSameSets( array( $english_parent, $german_parent ), $query->query['post_parent__in'] );
	}

	final public function test_ungrouped_record_stays_single_under_selected_language(): void {
		$post_id = $this->page( 'Single record', 'de' );

		$query = $this->query( 'de', '' );

		self::assertSame( array( $post_id ), wp_list_pluck( $query->posts, 'ID' ) );
		self::assertSame( array( $post_id ), $this->source()->get_post_translation_ids( $post_id ) );
	}

	final public function test_unauthorized_all_language_query_returns_zero_records(): void {
		$this->page( 'English', 'en' );
		$this->page( 'German', 'de' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$query = $this->query( 'all', '' );

		self::assertSame( array(), $query->posts );
		self::assertSame( array( 0 ), $query->query['post__in'] );
	}

	abstract protected function configure_linked_provider(): void;

	abstract protected function reset_provider(): void;

	abstract protected function assign_language( int $post_id, string $language ): void;

	abstract protected function link_posts( int $english, int $german ): void;

	abstract protected function assert_selected_query_context( WP_Query $query, string $language ): void;

	final protected function source(): Language_Source {
		return Plugin::create_language_source();
	}

	final protected function page( string $title, string $language, int $parent = 0 ): int {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		$this->assign_language( $post_id, $language );
		if ( 0 < $parent ) {
			$updated = wp_update_post(
				array(
					'ID'          => $post_id,
					'post_parent' => $parent,
				),
				true
			);
			self::assertNotWPError( $updated );
			self::assertSame( $post_id, $updated );
		}

		return $post_id;
	}

	final protected function query( string $language, string $parent ): WP_Query {
		return ( new Editor_Query( $this->source() ) )->query_posts( 'page', array(), '', '', '', '', $language, $parent, 1, 100 );
	}
}
