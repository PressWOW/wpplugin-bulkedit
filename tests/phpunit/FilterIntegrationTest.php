<?php
/**
 * Integration tests for editor filters, column carry-over, and query performance.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Admin\Editor_Page;
use PressWOW\BulkEdit\Admin\Editor_Query;
use PressWOW\BulkEdit\Admin\Editor_Table_Renderer;
use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Language_Source;
use WP_Query;
use WP_UnitTestCase;

final class FilterIntegrationTest extends WP_UnitTestCase {

	public function tear_down(): void {
		$_GET = array();
		wp_set_current_user( 0 );
		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * Minimal Language_Source stub for Editor_Page dropdown/translation-group tests.
	 *
	 * @param array<string, string>       $languages    Configured languages.
	 * @param array<int, array<int, int>> $translations Optional post ID => translation group map.
	 */
	private function stub_language_source( array $languages, array $translations = array() ): Language_Source {
		return new class( $languages, $translations ) implements Language_Source {
			/**
			 * @param array<string, string>       $languages    Languages.
			 * @param array<int, array<int, int>> $translations Translation groups.
			 */
			public function __construct( private array $languages, private array $translations ) {}

			public function get_languages(): array {
				return $this->languages;
			}

			public function get_post_translation_ids( int $post_id ): array {
				return $post_id > 0 ? ( $this->translations[ $post_id ] ?? array( $post_id ) ) : array();
			}

			public function query_posts( array $args, string $language ): WP_Query {
				return new WP_Query( $args );
			}
		};
	}

	private function render( Editor_Page $page, array $get ): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'tools_page_pwbulk-editor' );
		$_GET = array_merge( array( 'page' => 'pwbulk-editor' ), $get );

		ob_start();
		$page->render();

		return (string) ob_get_clean();
	}

	public function test_language_dropdown_renders_configured_options_resets_invalid_slug_and_hides_when_empty(): void {
		$configured = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->stub_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) ) )
		);

		$selected_html = $this->render( $configured, array( 'pwbulk_type' => 'post', 'pwbulk_lang' => 'de' ) );
		self::assertStringContainsString( 'name="pwbulk_lang"', $selected_html );
		self::assertStringContainsString( 'value="all"', $selected_html );
		self::assertStringContainsString( 'value="en"', $selected_html );
		self::assertMatchesRegularExpression( '/<option[^>]*value="de"[^>]*selected/', $selected_html );

		$invalid_html = $this->render( $configured, array( 'pwbulk_type' => 'post', 'pwbulk_lang' => 'es' ) );
		self::assertMatchesRegularExpression( '/<option[^>]*value=""[^>]*selected/', $invalid_html );
		self::assertStringNotContainsString( 'value="es"', $invalid_html );

		$empty      = new Editor_Page( new Field_Registry(), new Editor_Query( $this->stub_language_source( array() ) ) );
		$empty_html = $this->render( $empty, array( 'pwbulk_type' => 'post' ) );
		self::assertStringNotContainsString( 'name="pwbulk_lang"', $empty_html );
	}

	public function test_parent_dropdown_lists_only_parents_ordered_by_menu_order_then_title_and_omits_non_hierarchical(): void {
		$page = new Editor_Page( new Field_Registry() );
		self::assertStringNotContainsString( 'name="pwbulk_parent"', $this->render( $page, array( 'pwbulk_type' => 'post' ) ) );

		$bravo   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Bravo', 'menu_order' => 2 ) );
		$alpha   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Alpha', 'menu_order' => 1 ) );
		$charlie = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Charlie', 'menu_order' => 1 ) );
		foreach ( array( $bravo, $alpha, $charlie ) as $parent_id ) {
			self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent_id ) );
		}
		$childless = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Lonely' ) );

		$html = $this->render( $page, array( 'pwbulk_type' => 'page' ) );

		self::assertStringContainsString( 'name="pwbulk_parent"', $html );
		self::assertStringContainsString( 'value="top"', $html );
		self::assertStringNotContainsString( 'value="' . $childless . '"', $html );

		$pos_alpha   = strpos( $html, 'value="' . $alpha . '"' );
		$pos_charlie = strpos( $html, 'value="' . $charlie . '"' );
		$pos_bravo   = strpos( $html, 'value="' . $bravo . '"' );
		self::assertNotFalse( $pos_alpha );
		self::assertNotFalse( $pos_charlie );
		self::assertNotFalse( $pos_bravo );
		self::assertLessThan( $pos_charlie, $pos_alpha );
		self::assertLessThan( $pos_bravo, $pos_charlie );
	}

	public function test_parent_filter_scopes_rows_for_specific_parent_top_level_and_translated_parents(): void {
		$en_parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'EN Parent' ) );
		$de_parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'DE Parent' ) );
		$other     = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Other Parent' ) );

		$en_child = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $en_parent ) );
		$de_child = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $de_parent ) );
		$foreign  = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $other ) );

		$plain_page = new Editor_Page( new Field_Registry() );

		$children_html = $this->render( $plain_page, array( 'pwbulk_type' => 'page', 'pwbulk_parent' => (string) $en_parent ) );
		self::assertStringContainsString( 'data-post-id="' . $en_child . '"', $children_html );
		self::assertStringNotContainsString( 'data-post-id="' . $foreign . '"', $children_html );

		$top_html = $this->render( $plain_page, array( 'pwbulk_type' => 'page', 'pwbulk_parent' => 'top' ) );
		self::assertStringContainsString( 'data-post-id="' . $en_parent . '"', $top_html );
		self::assertStringNotContainsString( 'data-post-id="' . $en_child . '"', $top_html );

		$multilingual_page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query(
				$this->stub_language_source(
					array( 'en' => 'English', 'de' => 'Deutsch' ),
					array( $en_parent => array( $en_parent, $de_parent ) )
				)
			)
		);
		$translated_html = $this->render( $multilingual_page, array( 'pwbulk_type' => 'page', 'pwbulk_parent' => (string) $en_parent ) );
		self::assertStringContainsString( 'data-post-id="' . $en_child . '"', $translated_html );
		self::assertStringContainsString( 'data-post-id="' . $de_child . '"', $translated_html );
		self::assertStringNotContainsString( 'data-post-id="' . $foreign . '"', $translated_html );

		$editor_query = new Editor_Query();
		$non_hier     = $editor_query->query_posts( 'post', array(), '', '', '', '', '', '42', 1, 100 );
		self::assertArrayNotHasKey( 'post_parent', $non_hier->query );
		self::assertArrayNotHasKey( 'post_parent__in', $non_hier->query );
	}

	public function test_parent_options_paginate_across_bounded_batches_preserving_order(): void {
		$echo    = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Echo', 'menu_order' => 3 ) );
		$alpha   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Alpha', 'menu_order' => 1 ) );
		$delta   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Delta', 'menu_order' => 2 ) );
		$bravo   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Bravo', 'menu_order' => 1 ) );
		$charlie = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Charlie', 'menu_order' => 2 ) );

		foreach ( array( $echo, $alpha, $delta, $bravo, $charlie ) as $parent_id ) {
			self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent_id ) );
		}
		self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Childless' ) );

		$captured = array();
		$listener = static function ( WP_Query $query ) use ( &$captured ): void {
			if ( 'page' === $query->get( 'post_type' ) && ! empty( $query->get( 'post__in' ) ) ) {
				$captured[] = array(
					'posts_per_page'         => $query->get( 'posts_per_page' ),
					'paged'                  => $query->get( 'paged' ),
					'no_found_rows'          => $query->get( 'no_found_rows' ),
					'update_post_meta_cache' => $query->get( 'update_post_meta_cache' ),
					'update_post_term_cache' => $query->get( 'update_post_term_cache' ),
				);
			}
		};

		add_action( 'pre_get_posts', $listener );
		try {
			$options = ( new Editor_Query() )->get_parent_options( 'page', 2 );
		} finally {
			remove_action( 'pre_get_posts', $listener );
		}

		self::assertCount( 3, $captured );
		self::assertSame( array( 1, 2, 3 ), array_column( $captured, 'paged' ) );
		foreach ( $captured as $batch ) {
			self::assertSame( 2, $batch['posts_per_page'] );
			self::assertTrue( $batch['no_found_rows'] );
			self::assertFalse( $batch['update_post_meta_cache'] );
			self::assertFalse( $batch['update_post_term_cache'] );
		}
		self::assertSame(
			array( $alpha => 'Alpha', $bravo => 'Bravo', $charlie => 'Charlie', $delta => 'Delta', $echo => 'Echo' ),
			$options
		);
	}

	public function test_refreshed_filter_form_carries_valid_filters_columns_and_falls_back_on_invalid_inputs(): void {
		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->stub_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) ) )
		);

		$switched = $page->get_refreshed_filter_form_html(
			'page',
			'draft',
			'de',
			array( 'post_title', 'post_status' ),
			array( 'post_title', 'post_excerpt', 'post_status' )
		);
		self::assertMatchesRegularExpression( '/<option[^>]*value="page"[^>]*selected/', $switched );
		self::assertMatchesRegularExpression( '/<option[^>]*value="draft"[^>]*selected/', $switched );
		self::assertMatchesRegularExpression( '/<option[^>]*value="de"[^>]*selected/', $switched );
		self::assertStringContainsString( 'name="pwbulk_parent"', $switched );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $switched );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_status">', $switched );
		self::assertStringContainsString( '<input type="hidden" name="known_fields[]" value="post_excerpt">', $switched );

		$invalid = $page->get_refreshed_filter_form_html( 'not-a-real-type', 'bogus', 'es' );
		self::assertMatchesRegularExpression( '/<option[^>]*value="post"[^>]*selected/', $invalid );
		self::assertStringNotContainsString( 'value="bogus"', $invalid );
		self::assertStringNotContainsString( 'value="es"', $invalid );
		self::assertStringNotContainsString( 'name="fields[]"', $invalid );
	}

	public function test_column_selection_and_filters_carry_over_across_switches_and_pagination(): void {
		$page = new Editor_Page( new Field_Registry() );

		$default_html = $this->render( $page, array( 'pwbulk_type' => 'post' ) );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $default_html );

		// Post-type switch with known_fields[]: kept stays on, deselected stays off, new-to-type uses default.
		$carry_html = $this->render(
			$page,
			array(
				'pwbulk_type'  => 'post',
				'fields'       => array( 'post_title', 'post_date' ),
				'known_fields' => array( 'post_title', 'post_excerpt', 'post_date', 'post_status', 'post_author', 'post_name' ),
			)
		);
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $carry_html );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_date">', $carry_html );
		self::assertStringNotContainsString( '<input type="hidden" name="fields[]" value="post_excerpt">', $carry_html );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="category">', $carry_html );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_tag">', $carry_html );

		// Hand-built URL without known_fields[]: pure intersection.
		$direct_html = $this->render( $page, array( 'pwbulk_type' => 'post', 'fields' => array( 'post_title' ) ) );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $direct_html );
		self::assertStringNotContainsString( '<input type="hidden" name="fields[]" value="category">', $direct_html );
		self::assertStringNotContainsString( '<input type="hidden" name="fields[]" value="post_excerpt">', $direct_html );

		// Pagination + field-toggle preserve parent, language, and known_fields[].
		$parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Parent' ) );
		self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent ) );

		$paged_page  = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->stub_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) ) )
		);
		$force_pages = static fn(): int => 101;
		add_filter( 'found_posts', $force_pages );

		try {
			$paged_html = $this->render(
				$paged_page,
				array(
					'pwbulk_type'   => 'page',
					'pwbulk_parent' => (string) $parent,
					'pwbulk_lang'   => 'de',
					'fields'        => array( 'post_title' ),
					'known_fields'  => array( 'post_title', 'post_excerpt' ),
				)
			);
		} finally {
			remove_filter( 'found_posts', $force_pages );
		}

		self::assertStringContainsString( '<input type="hidden" name="pwbulk_parent" value="' . $parent . '">', $paged_html );
		self::assertStringContainsString( '<input type="hidden" name="pwbulk_lang" value="de">', $paged_html );
		self::assertStringContainsString( '<input type="hidden" name="known_fields[]" value="post_excerpt">', $paged_html );

		// Scope pagination link assertions strictly to `.pwbulk-pagination__links` so hidden form inputs cannot cause false positives.
		self::assertSame( 1, preg_match( '/<span class="pwbulk-pagination__links">(.*?)<\/span><\/div>/s', $paged_html, $matches ) );
		$pagination_links = $matches[1];
		self::assertStringContainsString( '<a ', $pagination_links );
		self::assertStringContainsString( 'pwbulk_parent=' . $parent, $pagination_links );
		self::assertStringContainsString( 'pwbulk_lang=de', $pagination_links );
		self::assertMatchesRegularExpression( '/known_fields(%5B|\[).*?post_excerpt/', $pagination_links );
	}

	public function test_pagination_links_ignore_polluted_request_uri_and_use_normalized_params(): void {
		self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->stub_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) ) )
		);

		$force_pages       = static fn(): int => 101;
		$saved_request_uri = $_SERVER['REQUEST_URI'] ?? null;
		$_SERVER['REQUEST_URI'] = '/wp-admin/tools.php?page=pwbulk-editor&pwbulk_type=wp_block&filter_action=Apply+Filters&pwbulk_lang=bogus';
		add_filter( 'found_posts', $force_pages );

		try {
			$html = $this->render(
				$page,
				array(
					'pwbulk_type'   => 'wp_block',
					'filter_action' => 'Apply Filters',
					'pwbulk_lang'   => 'bogus',
				)
			);
		} finally {
			remove_filter( 'found_posts', $force_pages );
			if ( null === $saved_request_uri ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $saved_request_uri;
			}
		}

		self::assertSame( 1, preg_match( '/<span class="pwbulk-pagination__links">(.*?)<\/span><\/div>/s', $html, $matches ) );
		self::assertGreaterThan( 0, preg_match_all( '/<a\b[^>]*\bhref="([^"]+)"/', $matches[1], $href_matches ) );

		foreach ( $href_matches[1] as $raw_href ) {
			$decoded = html_entity_decode( $raw_href, ENT_QUOTES, 'UTF-8' );
			parse_str( (string) wp_parse_url( $decoded, PHP_URL_QUERY ), $query );

			self::assertSame( 'pwbulk-editor', $query['page'] ?? null );
			self::assertSame( 'post', $query['pwbulk_type'] ?? null );
			self::assertArrayNotHasKey( 'filter_action', $query );
			self::assertArrayNotHasKey( 'pwbulk_lang', $query );
		}
	}

	public function test_available_months_excludes_zero_date_drafts_and_orders_desc(): void {
		global $wpdb;

		self::factory()->post->create( array( 'post_status' => 'publish', 'post_date' => '2025-11-05 09:00:00' ) );
		self::factory()->post->create( array( 'post_status' => 'publish', 'post_date' => '2026-03-10 12:00:00' ) );
		$zero_draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => '0000-00-00 00:00:00',
				'post_date_gmt' => '0000-00-00 00:00:00',
			),
			array( 'ID' => $zero_draft ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		clean_post_cache( $zero_draft );

		self::assertSame(
			array(
				array( 'year' => 2026, 'month' => 3 ),
				array( 'year' => 2025, 'month' => 11 ),
			),
			( new Editor_Query() )->get_available_months( 'post' )
		);
	}

	public function test_taxonomy_dropdown_queries_are_bounded_and_shared_between_filters_and_table(): void {
		$category_id = self::factory()->category->create( array( 'name' => 'Shared Term' ) );
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		wp_set_post_categories( $post_id, array( $category_id ) );

		$captured_calls = array();
		$terms_args_spy = static function ( array $args, array $taxonomies ) use ( &$captured_calls ): array {
			if ( empty( $args['object_ids'] ) && in_array( 'category', $taxonomies, true ) ) {
				$captured_calls[] = $args;
			}

			return $args;
		};

		add_filter( 'get_terms_args', $terms_args_spy, 10, 2 );
		try {
			$html = $this->render( new Editor_Page( new Field_Registry() ), array( 'pwbulk_type' => 'post', 'fields' => array( 'post_title', 'category' ) ) );
		} finally {
			remove_filter( 'get_terms_args', $terms_args_spy, 10 );
		}

		self::assertCount( 1, $captured_calls );
		self::assertSame( Editor_Table_Renderer::TAXONOMY_TERMS_LIMIT, $captured_calls[0]['number'] );
		self::assertStringContainsString( 'Shared Term', $html );
	}
}
