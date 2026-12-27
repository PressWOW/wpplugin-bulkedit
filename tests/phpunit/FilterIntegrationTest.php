<?php
/**
 * Integration tests for the language and parent filters.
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

	protected function tearDown(): void {
		$_GET = array();
		set_current_screen( 'front' );

		parent::tearDown();
	}

	/**
	 * Build a fake language source with a fixed slug => name map.
	 *
	 * @param array<string, string>     $languages    Languages to expose.
	 * @param array<int, array<int, int>> $translations Optional post ID => translation-group map.
	 * @return Language_Source
	 */
	private function fake_language_source( array $languages, array $translations = array() ): Language_Source {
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
				if ( $post_id <= 0 ) {
					return array();
				}

				return $this->translations[ $post_id ] ?? array( $post_id );
			}

			public function query_posts( array $args, string $language ): WP_Query {
				if ( 'all' === $language ) {
					$args['lang'] = '';
				} elseif ( '' !== $language ) {
					$args['lang'] = $language;
				}

				return new WP_Query( $args );
			}
		};
	}

	/**
	 * Execute Editor_Query::query_posts() with default filter placeholders.
	 *
	 * @param Editor_Query $editor_query  Query service under test.
	 * @param string       $post_type     Post type.
	 * @param string       $language      Language filter value.
	 * @param string       $parent_filter Parent filter value.
	 * @return WP_Query
	 */
	private function run_query( Editor_Query $editor_query, string $post_type, string $language, string $parent_filter ): WP_Query {
		return $editor_query->query_posts( $post_type, array(), '', '', '', '', $language, $parent_filter, 1, 100 );
	}

	private function render( Editor_Page $page, array $get ): string {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		set_current_screen( 'tools_page_pwbulk-editor' );

		$_GET = array_merge( array( 'page' => 'pwbulk-editor' ), $get );

		ob_start();
		$page->render();

		return (string) ob_get_clean();
	}

	// -------------------------------------------------------------------
	// Language filter
	// -------------------------------------------------------------------

	public function test_language_dropdown_renders_options_and_marks_selection(): void {
		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query(
				$this->fake_language_source(
					array(
						'en' => 'English',
						'de' => 'Deutsch',
					)
				)
			)
		);

		$html = $this->render(
			$page,
			array(
				'pwbulk_type' => 'post',
				'pwbulk_lang' => 'de',
			)
		);

		self::assertStringContainsString( 'name="pwbulk_lang"', $html );
		self::assertStringContainsString( 'Current language', $html );
		self::assertStringContainsString( 'All languages', $html );
		self::assertStringContainsString( 'English', $html );
		self::assertStringContainsString( 'Deutsch', $html );
		self::assertMatchesRegularExpression( "/value=\"de\"\\s+selected='selected'/", $html );
	}

	public function test_language_dropdown_absent_when_no_languages(): void {
		$page = new Editor_Page( new Field_Registry(), new Editor_Query( $this->fake_language_source( array() ) ) );

		$html = $this->render( $page, array( 'pwbulk_type' => 'post' ) );

		self::assertStringNotContainsString( 'name="pwbulk_lang"', $html );
	}

	public function test_invalid_language_value_resets_to_default(): void {
		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->fake_language_source( array( 'en' => 'English' ) ) )
		);

		// "es" is not configured; the default (Current language) must be selected.
		$html = $this->render(
			$page,
			array(
				'pwbulk_type' => 'post',
				'pwbulk_lang' => 'es',
			)
		);

		self::assertMatchesRegularExpression( "/value=\"\"\\s+selected='selected'/", $html );
		self::assertStringNotContainsString( 'value="es"', $html );
	}

	public function test_query_does_not_set_lang_for_default_selection(): void {
		$editor_query = new Editor_Query(
			$this->fake_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) )
		);

		$query = $this->run_query( $editor_query, 'post', '', '' );

		self::assertArrayNotHasKey( 'lang', $query->query );
	}

	public function test_query_forces_all_languages_with_empty_lang_arg(): void {
		$editor_query = new Editor_Query(
			$this->fake_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) )
		);

		$query = $this->run_query( $editor_query, 'post', 'all', '' );

		self::assertArrayHasKey( 'lang', $query->query );
		self::assertSame( '', $query->query['lang'] );
	}

	public function test_query_sets_specific_language_slug(): void {
		$editor_query = new Editor_Query(
			$this->fake_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) )
		);

		$query = $this->run_query( $editor_query, 'post', 'de', '' );

		self::assertSame( 'de', $query->query['lang'] );
	}

	public function test_query_ignores_language_when_no_languages_configured(): void {
		$editor_query = new Editor_Query( $this->fake_language_source( array() ) );

		$query = $this->run_query( $editor_query, 'post', 'de', '' );

		self::assertArrayNotHasKey( 'lang', $query->query );
	}

	// -------------------------------------------------------------------
	// Parent filter
	// -------------------------------------------------------------------

	public function test_parent_dropdown_absent_for_non_hierarchical_type(): void {
		$page = new Editor_Page( new Field_Registry() );

		$html = $this->render( $page, array( 'pwbulk_type' => 'post' ) );

		self::assertStringNotContainsString( 'name="pwbulk_parent"', $html );
	}

	public function test_parent_dropdown_lists_only_posts_with_children_ordered_by_menu_order_then_title(): void {
		// Parents (each gets a child below). Ordering target: menu_order ASC, then title ASC.
		$bravo   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Bravo', 'menu_order' => 2 ) );
		$alpha   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Alpha', 'menu_order' => 1 ) );
		$charlie = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Charlie', 'menu_order' => 1 ) );

		foreach ( array( $bravo, $alpha, $charlie ) as $parent_id ) {
			self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent_id ) );
		}

		// A childless page must not appear as an option.
		$childless = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Lonely' ) );

		$page = new Editor_Page( new Field_Registry() );
		$html = $this->render( $page, array( 'pwbulk_type' => 'page' ) );

		self::assertStringContainsString( 'name="pwbulk_parent"', $html );
		self::assertStringContainsString( 'All parents', $html );
		self::assertStringContainsString( 'Top level only', $html );

		// Childless page absent from options.
		self::assertStringNotContainsString( 'value="' . $childless . '"', $html );

		// Expected order: Alpha (mo1), Charlie (mo1), Bravo (mo2).
		$pos_alpha   = strpos( $html, 'value="' . $alpha . '"' );
		$pos_charlie = strpos( $html, 'value="' . $charlie . '"' );
		$pos_bravo   = strpos( $html, 'value="' . $bravo . '"' );

		self::assertNotFalse( $pos_alpha );
		self::assertNotFalse( $pos_charlie );
		self::assertNotFalse( $pos_bravo );
		self::assertTrue( $pos_alpha < $pos_charlie, 'Alpha should sort before Charlie (same menu order, title asc).' );
		self::assertTrue( $pos_charlie < $pos_bravo, 'Charlie (menu order 1) should sort before Bravo (menu order 2).' );
	}

	public function test_render_filters_rows_to_children_of_selected_parent(): void {
		$parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Parent' ) );
		$other  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Other Parent' ) );

		$child_a = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent ) );
		$child_b = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent ) );
		$foreign = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $other ) );

		$page = new Editor_Page( new Field_Registry() );
		$html = $this->render(
			$page,
			array(
				'pwbulk_type'   => 'page',
				'pwbulk_parent' => (string) $parent,
			)
		);

		self::assertStringContainsString( 'data-post-id="' . $child_a . '"', $html );
		self::assertStringContainsString( 'data-post-id="' . $child_b . '"', $html );
		self::assertStringNotContainsString( 'data-post-id="' . $foreign . '"', $html );
	}

	public function test_render_top_level_only_excludes_children(): void {
		$parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Root Page' ) );
		$child  = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent ) );

		$page = new Editor_Page( new Field_Registry() );
		$html = $this->render(
			$page,
			array(
				'pwbulk_type'   => 'page',
				'pwbulk_parent' => 'top',
			)
		);

		self::assertStringContainsString( 'data-post-id="' . $parent . '"', $html );
		self::assertStringNotContainsString( 'data-post-id="' . $child . '"', $html );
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

		$captured_queries = array();
		$capture_listener = static function ( WP_Query $query ) use ( &$captured_queries ): void {
			if ( 'page' === $query->get( 'post_type' ) && ! empty( $query->get( 'post__in' ) ) ) {
				$captured_queries[] = array(
					'posts_per_page'         => $query->get( 'posts_per_page' ),
					'paged'                  => $query->get( 'paged' ),
					'no_found_rows'          => $query->get( 'no_found_rows' ),
					'update_post_meta_cache' => $query->get( 'update_post_meta_cache' ),
					'update_post_term_cache' => $query->get( 'update_post_term_cache' ),
				);
			}
		};

		add_action( 'pre_get_posts', $capture_listener );

		try {
			$options = ( new Editor_Query() )->get_parent_options( 'page', 2 );
		} finally {
			remove_action( 'pre_get_posts', $capture_listener );
		}

		self::assertCount( 3, $captured_queries );
		self::assertSame( array( 1, 2, 3 ), array_column( $captured_queries, 'paged' ) );

		foreach ( $captured_queries as $batch ) {
			self::assertSame( 2, $batch['posts_per_page'] );
			self::assertTrue( $batch['no_found_rows'] );
			self::assertFalse( $batch['update_post_meta_cache'] );
			self::assertFalse( $batch['update_post_term_cache'] );
		}

		self::assertSame(
			array(
				$alpha   => 'Alpha',
				$bravo   => 'Bravo',
				$charlie => 'Charlie',
				$delta   => 'Delta',
				$echo    => 'Echo',
			),
			$options
		);
	}

	public function test_query_parent_args_for_each_selection(): void {
		$editor_query = new Editor_Query();

		$all = $this->run_query( $editor_query, 'page', '', '' );
		self::assertArrayNotHasKey( 'post_parent', $all->query );

		$top = $this->run_query( $editor_query, 'page', '', 'top' );
		self::assertSame( 0, $top->query['post_parent'] );

		// A specific parent is matched via post_parent__in (its translation group),
		// which collapses to just the selected ID when no languages are configured.
		$specific = $this->run_query( $editor_query, 'page', '', '42' );
		self::assertSame( array( 42 ), $specific->query['post_parent__in'] );
		self::assertArrayNotHasKey( 'post_parent', $specific->query );
	}

	public function test_query_expands_parent_to_translation_group_with_language_filter(): void {
		// Parent 42 (e.g. English) has translations 43 (German) and 44 (French).
		$editor_query = new Editor_Query(
			$this->fake_language_source(
				array( 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français' ),
				array( 42 => array( 42, 43, 44 ) )
			)
		);

		// Selecting the English parent plus the German language must still match,
		// because the query expands to every translated parent ID.
		$query = $this->run_query( $editor_query, 'page', 'de', '42' );

		self::assertSame( array( 42, 43, 44 ), $query->query['post_parent__in'] );
		self::assertSame( 'de', $query->query['lang'] );
		self::assertArrayNotHasKey( 'post_parent', $query->query );
	}

	public function test_query_ignores_parent_for_non_hierarchical_type(): void {
		$editor_query = new Editor_Query();

		$query = $this->run_query( $editor_query, 'post', '', '42' );

		self::assertArrayNotHasKey( 'post_parent', $query->query );
		self::assertArrayNotHasKey( 'post_parent__in', $query->query );
	}

	public function test_render_parent_filter_includes_children_of_translated_parents(): void {
		$en_parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'EN Parent' ) );
		$de_parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'DE Parent' ) );

		$en_child = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $en_parent ) );
		$de_child = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $de_parent ) );
		$foreign  = self::factory()->post->create( array( 'post_type' => 'page' ) );

		// The EN parent's translation group also contains the DE parent, so
		// filtering by the EN parent must surface the DE parent's children too.
		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query(
				$this->fake_language_source(
					array( 'en' => 'English', 'de' => 'Deutsch' ),
					array( $en_parent => array( $en_parent, $de_parent ) )
				)
			)
		);

		$html = $this->render(
			$page,
			array(
				'pwbulk_type'   => 'page',
				'pwbulk_parent' => (string) $en_parent,
			)
		);

		self::assertStringContainsString( 'data-post-id="' . $en_child . '"', $html );
		self::assertStringContainsString( 'data-post-id="' . $de_child . '"', $html );
		self::assertStringNotContainsString( 'data-post-id="' . $foreign . '"', $html );
	}

	// -------------------------------------------------------------------
	// Filter row refresh on post type change
	// -------------------------------------------------------------------

	public function test_refreshed_filter_form_switches_type_and_carries_universal_filters(): void {
		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->fake_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) ) )
		);

		$html = $page->get_refreshed_filter_form_html( 'page', 'draft', 'de' );

		self::assertMatchesRegularExpression( '/<option value="page"\s+selected/', $html );
		self::assertMatchesRegularExpression( "/value=\"draft\"\s+selected='selected'/", $html );
		self::assertMatchesRegularExpression( "/value=\"de\"\s+selected='selected'/", $html );

		// Hierarchical page exposes the parent filter. With no column selection
		// passed, nothing is echoed back as hidden inputs.
		self::assertStringContainsString( 'name="pwbulk_parent"', $html );
		self::assertStringNotContainsString( 'name="fields[]"', $html );
		self::assertStringNotContainsString( 'name="known_fields[]"', $html );
	}

	public function test_refreshed_filter_form_echoes_carried_column_selection(): void {
		$page = new Editor_Page( new Field_Registry() );

		// The post-type switch carries the previous active + known columns so a
		// later Apply Filters can preserve the selection.
		$html = $page->get_refreshed_filter_form_html(
			'post',
			'',
			'',
			array( 'post_title', 'post_status' ),
			array( 'post_title', 'post_excerpt', 'post_status' )
		);

		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $html );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_status">', $html );
		self::assertStringContainsString( '<input type="hidden" name="known_fields[]" value="post_excerpt">', $html );
	}

	public function test_refreshed_filter_form_falls_back_to_post_for_invalid_type(): void {
		$page = new Editor_Page( new Field_Registry() );

		$html = $page->get_refreshed_filter_form_html( 'not-a-real-type', '', '' );

		self::assertMatchesRegularExpression( '/<option value="post"\s+selected/', $html );
	}

	public function test_refreshed_filter_form_drops_invalid_carried_filters(): void {
		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->fake_language_source( array( 'en' => 'English' ) ) )
		);

		// "es" is not configured and "bogus" is not a filterable status; both must
		// fall back to their defaults rather than render a selected option.
		$html = $page->get_refreshed_filter_form_html( 'post', 'bogus', 'es' );

		self::assertStringNotContainsString( 'value="bogus"', $html );
		self::assertStringNotContainsString( 'value="es"', $html );
	}

	// -------------------------------------------------------------------
	// Field selection preserved across filter changes
	// -------------------------------------------------------------------

	public function test_filter_form_carries_active_fields_so_applying_filters_does_not_reset_columns(): void {
		$page = new Editor_Page( new Field_Registry() );

		// "post_status" is a non-default column; selecting it must survive a
		// filter submission via hidden inputs in the filter form.
		$html = $this->render(
			$page,
			array(
				'pwbulk_type' => 'post',
				'fields'      => array( 'post_status' ),
			)
		);

		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_status">', $html );
	}

	public function test_filter_form_carries_default_fields_when_no_selection_in_url(): void {
		$page = new Editor_Page( new Field_Registry() );

		// With no explicit selection, the default columns must still be carried
		// so the first filter submission keeps them rather than re-deriving them.
		$html = $this->render( $page, array( 'pwbulk_type' => 'post' ) );

		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $html );
	}

	public function test_switching_post_type_keeps_selection_and_defaults_new_columns(): void {
		$page = new Editor_Page( new Field_Registry() );

		// Simulate landing on "post" after switching from "page": the user kept
		// post_title and post_date but had turned post_excerpt off. The known set
		// is every column that existed for "page" (no category/post_tag there).
		$html = $this->render(
			$page,
			array(
				'pwbulk_type'  => 'post',
				'fields'       => array( 'post_title', 'post_date' ),
				'known_fields' => array( 'post_title', 'post_excerpt', 'post_date', 'post_status', 'post_author', 'post_name' ),
			)
		);

		// Kept columns stay on.
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $html );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_date">', $html );

		// A column the user turned off stays off even though its default is on.
		self::assertStringNotContainsString( '<input type="hidden" name="fields[]" value="post_excerpt">', $html );

		// Columns new to "post" (category, post_tag) were not in the known set, so
		// they fall back to their own default (on).
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="category">', $html );
		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_tag">', $html );
	}

	public function test_without_known_fields_selection_is_pure_intersection(): void {
		$page = new Editor_Page( new Field_Registry() );

		// Legacy URL: only fields[] is present (no known_fields[]). New-to-type
		// default columns must NOT be re-added; the active set is exactly the
		// requested columns that exist for the type.
		$html = $this->render(
			$page,
			array(
				'pwbulk_type' => 'post',
				'fields'      => array( 'post_title' ),
			)
		);

		self::assertStringContainsString( '<input type="hidden" name="fields[]" value="post_title">', $html );
		self::assertStringNotContainsString( '<input type="hidden" name="fields[]" value="category">', $html );
		self::assertStringNotContainsString( '<input type="hidden" name="fields[]" value="post_excerpt">', $html );
	}

	public function test_filters_are_preserved_across_pagination_links(): void {
		// Two parents with enough children to force a second page would be heavy;
		// instead assert the parent + language values are carried in the field
		// toggle form, which uses the same preservation list as pagination.
		$parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Parent' ) );
		self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent ) );

		$page = new Editor_Page(
			new Field_Registry(),
			new Editor_Query( $this->fake_language_source( array( 'en' => 'English', 'de' => 'Deutsch' ) ) )
		);

		$html = $this->render(
			$page,
			array(
				'pwbulk_type'   => 'page',
				'pwbulk_parent' => (string) $parent,
				'pwbulk_lang'   => 'de',
			)
		);

		self::assertMatchesRegularExpression( '/<input type="hidden" name="pwbulk_parent" value="' . $parent . '">/', $html );
		self::assertStringContainsString( '<input type="hidden" name="pwbulk_lang" value="de">', $html );
	}

	public function test_available_months_excludes_zero_date_drafts_and_orders_desc(): void {
		global $wpdb;

		self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_date'   => '2025-11-05 09:00:00',
			)
		);
		self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_date'   => '2026-03-10 12:00:00',
			)
		);
		$zero_draft = self::factory()->post->create(
			array(
				'post_status' => 'draft',
			)
		);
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

		$months = ( new Editor_Query() )->get_available_months( 'post' );

		self::assertSame(
			array(
				array(
					'year'  => 2026,
					'month' => 3,
				),
				array(
					'year'  => 2025,
					'month' => 11,
				),
			),
			$months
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
			$page = new Editor_Page( new Field_Registry() );
			$html = $this->render(
				$page,
				array(
					'pwbulk_type' => 'post',
					'fields'      => array( 'post_title', 'category' ),
				)
			);
		} finally {
			remove_filter( 'get_terms_args', $terms_args_spy, 10 );
		}

		self::assertCount( 1, $captured_calls );
		self::assertSame( Editor_Table_Renderer::TAXONOMY_TERMS_LIMIT, $captured_calls[0]['number'] );
		self::assertStringContainsString( 'Shared Term', $html );
	}

	public function test_known_fields_preserved_in_pagination_links_and_field_toggle_form(): void {
		self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Paged Carry Over' ) );

		$force_pages = static fn(): int => 101;
		add_filter( 'found_posts', $force_pages );

		try {
			$page = new Editor_Page( new Field_Registry() );
			$html = $this->render(
				$page,
				array(
					'pwbulk_type'  => 'post',
					'fields'       => array( 'post_title' ),
					'known_fields' => array( 'post_title', 'post_excerpt' ),
				)
			);
		} finally {
			remove_filter( 'found_posts', $force_pages );
		}

		self::assertStringContainsString( '<input type="hidden" name="known_fields[]" value="post_title">', $html );
		self::assertStringContainsString( '<input type="hidden" name="known_fields[]" value="post_excerpt">', $html );
		self::assertMatchesRegularExpression( '/known_fields(%5B|\[).*?post_excerpt/', $html );
	}
}
