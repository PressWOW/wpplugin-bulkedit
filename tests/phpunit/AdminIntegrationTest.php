<?php
/**
 * Admin integration tests.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Admin\Editor_Page;
use PressWOW\BulkEdit\Admin\Editor_Table_Renderer;
use PressWOW\BulkEdit\Admin\Post_List_Integration;
use PressWOW\BulkEdit\Plugin;
use PressWOW\BulkEdit\Services\Field_Registry;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Server;
use WP_Term;
use WP_UnitTestCase;

final class AdminIntegrationTest extends WP_UnitTestCase {

	public function tear_down(): void {
		$_GET = array();
		wp_set_current_user( 0 );
		wp_dequeue_script( 'pwbulk-editor' );
		wp_deregister_script( 'pwbulk-editor' );
		wp_dequeue_style( 'pwbulk-editor' );
		wp_deregister_style( 'pwbulk-editor' );
		set_current_screen( 'front' );

		parent::tear_down();
	}

	public function test_editor_assets_are_gated_to_plugin_screen_deferred_and_null_safe(): void {
		$page = new Editor_Page( new Field_Registry() );

		foreach ( array( 'dashboard_page_other', null, array( 'tools_page_pwbulk-editor' ) ) as $invalid_hook ) {
			$page->enqueue_assets( $invalid_hook );
			self::assertFalse( wp_script_is( 'pwbulk-editor', 'enqueued' ) );
		}

		$page->enqueue_assets( 'tools_page_pwbulk-editor' );
		self::assertTrue( wp_script_is( 'pwbulk-editor', 'enqueued' ) );
		self::assertTrue( wp_style_is( 'pwbulk-editor', 'enqueued' ) );
		self::assertContains( 'wp-theme', wp_styles()->registered['pwbulk-editor']->deps );
		self::assertNotContains( 'jquery', wp_scripts()->registered['pwbulk-editor']->deps );
		self::assertSame( 'defer', wp_scripts()->get_data( 'pwbulk-editor', 'strategy' ) );

		$localized = (string) wp_scripts()->get_data( 'pwbulk-editor', 'data' );
		self::assertStringContainsString( 'pwbulkSettings', $localized );
		self::assertStringContainsString( 'pwbulk/v1/', $localized );
		self::assertStringContainsString( '"nonce"', $localized );
	}

	public function test_plugin_init_omits_textdomain_is_idempotent_and_rest_routes_serve_filters(): void {
		global $wp_rest_server, $wp_filter;

		$saved_server = $wp_rest_server;
		self::assertFalse( is_textdomain_loaded( 'presswow-bulkedit' ) );

		try {
			$plugin       = Plugin::instance();
			$before_count = count( $wp_filter['rest_api_init']->callbacks[5] ?? array() );
			$plugin->init();
			$plugin->init();
			self::assertSame( $before_count, count( $wp_filter['rest_api_init']->callbacks[5] ?? array() ) );
			self::assertFalse( is_textdomain_loaded( 'presswow-bulkedit' ) );

			$wp_rest_server = new WP_REST_Server();
			do_action( 'rest_api_init', $wp_rest_server );

			$routes = $wp_rest_server->get_routes();
			self::assertArrayHasKey( '/pwbulk/v1/filters', $routes );
			self::assertArrayHasKey( '/pwbulk/v1/update', $routes );
			self::assertArrayHasKey( '/pwbulk/v1/quick-view/(?P<id>[\d]+)', $routes );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
			$response = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/pwbulk/v1/filters' ) );
			self::assertSame( 200, $response->get_status() );
		} finally {
			$wp_rest_server = $saved_server;
		}
	}

	public function test_post_list_integration_redirects_for_posts_and_media_ignores_other_actions_and_handles_nulls(): void {
		$integration = new Post_List_Integration();

		set_current_screen( 'edit-post' );
		$post_views   = $integration->add_bulk_edit_view( array( 'all' => '<a href="#">All</a>' ) );
		$post_actions = $integration->add_bulk_action( array() );
		$post_url     = $integration->handle_bulk_action( admin_url( 'edit.php' ), 'pwbulk_edit', array( 12, 34 ) );
		parse_str( (string) wp_parse_url( $post_url, PHP_URL_QUERY ), $post_query );

		self::assertArrayHasKey( 'pwbulk', $post_views );
		self::assertStringContainsString( 'page=pwbulk-editor', $post_views['pwbulk'] );
		self::assertArrayHasKey( 'pwbulk_edit', $post_actions );
		self::assertSame( 'pwbulk-editor', $post_query['page'] ?? null );
		self::assertSame( 'post', $post_query['pwbulk_type'] ?? null );
		self::assertSame( '12,34', $post_query['post_ids'] ?? null );

		set_current_screen( 'upload' );
		$upload_views   = $integration->add_bulk_edit_view( array() );
		$upload_actions = $integration->add_bulk_action( array( 'delete' => 'Delete' ) );
		$redirect       = admin_url( 'upload.php' );
		$upload_url     = $integration->handle_bulk_action( $redirect, 'pwbulk_edit', array( 7, 8 ) );

		self::assertStringContainsString( 'pwbulk_type=attachment', $upload_views['pwbulk'] );
		self::assertArrayHasKey( 'delete', $upload_actions );
		self::assertArrayHasKey( 'pwbulk_edit', $upload_actions );
		self::assertSame( $redirect, $integration->handle_bulk_action( $redirect, 'delete', array( 1, 2 ) ) );
		self::assertStringContainsString( 'pwbulk_type=attachment', $upload_url );
		self::assertStringContainsString( 'post_ids=7,8', $upload_url );

		$GLOBALS['current_screen'] = null;
		self::assertSame( array(), $integration->add_bulk_edit_view( null ) );
		self::assertArrayHasKey( 'pwbulk_edit', $integration->add_bulk_action( null ) );
		self::assertSame( '', $integration->handle_bulk_action( null, null, null ) );

		$integration->register_post_type_hooks();
		try {
			self::assertNotFalse( has_filter( 'views_edit-post', array( $integration, 'add_bulk_edit_view' ) ) );
			self::assertFalse( has_filter( 'views_edit-wp_block', array( $integration, 'add_bulk_edit_view' ) ) );
			self::assertFalse( has_filter( 'views_edit-wp_navigation', array( $integration, 'add_bulk_edit_view' ) ) );
		} finally {
			foreach ( array_keys( Field_Registry::get_supported_post_type_names() ) as $pt ) {
				$screen = 'attachment' === $pt ? 'upload' : 'edit-' . $pt;
				remove_filter( 'views_' . $screen, array( $integration, 'add_bulk_edit_view' ) );
				remove_filter( 'bulk_actions-' . $screen, array( $integration, 'add_bulk_action' ) );
				remove_filter( 'handle_bulk_actions-' . $screen, array( $integration, 'handle_bulk_action' ) );
			}
		}
	}

	public function test_editor_page_renders_fixed_post_mode_empty_state_fse_fallback_and_malformed_params_safely(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Bulk Render Title',
				'post_excerpt' => 'Short excerpt',
			)
		);

		wp_set_current_user( $user_id );
		set_current_screen( 'tools_page_pwbulk-editor' );
		$page = new Editor_Page( new Field_Registry() );

		// Fixed-post mode hides filters and renders character recommendations.
		$_GET = array(
			'page'        => 'pwbulk-editor',
			'pwbulk_type' => 'post',
			'post_ids'    => (string) $post_id,
			'fields'      => array( 'post_title', 'post_excerpt' ),
		);
		ob_start();
		$page->render();
		$fixed_html = (string) ob_get_clean();

		self::assertStringContainsString( 'data-post-id="' . $post_id . '"', $fixed_html );
		self::assertStringContainsString( 'Bulk Render Title', $fixed_html );
		self::assertStringContainsString( 'pwbulk-field-toggle', $fixed_html );
		self::assertStringContainsString( 'data-character-recommendations=', $fixed_html );
		self::assertStringContainsString( 'pwbulk-character-recommendation', $fixed_html );
		self::assertStringNotContainsString( 'id="pwbulk-post-type"', $fixed_html );

		// Empty result set renders no-results notice without table.
		$_GET = array( 'page' => 'pwbulk-editor', 'pwbulk_type' => 'post', 'post_status' => 'future' );
		ob_start();
		$page->render();
		$empty_html = (string) ob_get_clean();
		self::assertStringContainsString( 'pwbulk-no-results', $empty_html );
		self::assertStringNotContainsString( '<table class="pwbulk-table', $empty_html );

		// Excluded FSE post types fall back to post in refreshed filter bar.
		$fse_html = $page->get_refreshed_filter_form_html( 'wp_block', '', '' );
		self::assertStringNotContainsString( 'value="wp_block"', $fse_html );
		self::assertStringNotContainsString( 'value="wp_navigation"', $fse_html );
		self::assertMatchesRegularExpression( '/<option value="post"\s+selected/', $fse_html );

		// Malformed array query params do not fatal or break rendering.
		$_GET = array(
			'page'          => 'pwbulk-editor',
			'pwbulk_type'   => array( 'post' ),
			'post_ids'      => array( '1,2' ),
			'fields'        => array( array( 'nested' ), 'post_title' ),
			'known_fields'  => array( array( 'nested' ), 'post_excerpt' ),
			'paged'         => array( '2' ),
			'm'             => array( '202601' ),
			'post_status'   => array( 'publish' ),
			'taxonomy'      => array( 'category' ),
			'term'          => array( 'news' ),
			'pwbulk_lang'   => array( 'en' ),
			'pwbulk_parent' => array( 'top' ),
		);
		ob_start();
		$page->render();
		self::assertStringContainsString( 'pwbulk-filters', (string) ob_get_clean() );
	}

	public function test_editor_page_renders_supported_field_controls_and_pwbulk_after_field_input_action(): void {
		$meta_defs = array(
			array(
				'name'           => 'Meta Text',
				'key'            => '_m_text',
				'type'           => 'text',
				'field_type'     => 'meta',
				'default'        => true,
				'ai'             => true,
				'ai_prompt'      => 'Generate headline.',
				'ai_prompt_file' => '/plugins/my-plugin/prompts/headline.md',
				'ai_skills'      => array( 'brand-guidelines' ),
			),
			array( 'name' => 'Meta Area', 'key' => '_m_area', 'type' => 'textarea', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta Num', 'key' => '_m_num', 'type' => 'number', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta Date', 'key' => '_m_date', 'type' => 'date', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta Time', 'key' => '_m_time', 'type' => 'time', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta DT', 'key' => '_m_dt', 'type' => 'datetime', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta Check', 'key' => '_m_check', 'type' => 'checkbox', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta URL', 'key' => '_m_url', 'type' => 'url', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta Email', 'key' => '_m_email', 'type' => 'email', 'field_type' => 'meta', 'default' => true ),
			array( 'name' => 'Meta Select', 'key' => '_m_select', 'type' => 'select', 'field_type' => 'meta', 'default' => true, 'options' => array( 'learn' => 'Learn', 'buy' => 'Buy' ) ),
			array(
				'name'        => 'Channels',
				'key'         => '_m_multi',
				'type'        => 'multi_select',
				'field_type'  => 'meta',
				'default'     => true,
				'empty_label' => 'None',
				'operations'  => array( 'set', 'add', 'remove' ),
				'options'     => array( 'newsletter' => 'Newsletter', 'social' => 'Social' ),
			),
		);

		$user_id     = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$category_id = self::factory()->category->create( array( 'name' => 'Admin Render Category' ) );
		$post_id     = self::factory()->post->create(
			array(
				'post_title'   => 'Render Every Field',
				'post_excerpt' => 'Excerpt body',
				'post_status'  => 'draft',
				'post_author'  => $user_id,
			)
		);
		wp_set_post_categories( $post_id, array( $category_id ) );
		wp_set_post_tags( $post_id, 'alpha, beta' );
		update_post_meta( $post_id, '_m_multi', array( 'newsletter' ) );

		$fields_filter = static fn( array $fields ): array => array_merge( $fields, $meta_defs );
		$fired_keys    = array();
		$ai_field_seen = null;
		$after_action  = static function ( WP_Post $post, array $field ) use ( &$fired_keys, &$ai_field_seen, $post_id ): void {
			self::assertSame( $post_id, $post->ID );
			$fired_keys[] = $field['field_type'] . ':' . $field['key'];
			if ( '_m_text' === $field['key'] ) {
				$ai_field_seen = $field;
			}
			printf( '<span class="pwbulk-after-hook" data-hook-key="%s"></span>', esc_attr( (string) $field['key'] ) );
		};

		add_filter( 'pwbulk_register_fields', $fields_filter );
		add_action( 'pwbulk_after_field_input', $after_action, 10, 2 );

		try {
			wp_set_current_user( $user_id );
			set_current_screen( 'tools_page_pwbulk-editor' );

			$_GET = array(
				'page'        => 'pwbulk-editor',
				'pwbulk_type' => 'post',
				'fields'      => array_merge(
					array( 'post_title', 'post_excerpt', 'post_date', 'post_status', 'post_author', 'post_name', 'category', 'post_tag' ),
					array_column( $meta_defs, 'key' )
				),
			);

			ob_start();
			( new Editor_Page( new Field_Registry() ) )->render();
			$html = (string) ob_get_clean();
		} finally {
			remove_filter( 'pwbulk_register_fields', $fields_filter );
			remove_action( 'pwbulk_after_field_input', $after_action, 10 );
		}

		// Rendered control assertions (native <details>, Popover dropdown, all input types).
		foreach ( array( 'id="pwbulk-post-type"', 'id="pwbulk-post-status"', '<details class="pwbulk-field-toggle"', 'class="pwbulk-dropdown"', 'popover="auto"', 'pwbulk-field--tags', 'type="number"', 'type="date"', 'type="time"', 'type="datetime-local"', 'type="checkbox"', 'type="url"', 'type="email"', 'data-field-key="_m_select"', 'pwbulk-dropdown__operation' ) as $snippet ) {
			self::assertStringContainsString( $snippet, $html );
		}
		self::assertMatchesRegularExpression( '/<input type="checkbox" value="newsletter"\s+checked/', $html );

		// pwbulk_after_field_input fires ONLY for supported post_field (text, textarea) and meta (non-checkbox/non-select) types.
		self::assertSameSets(
			array(
				'post_field:post_title',
				'post_field:post_excerpt',
				'post_field:post_name',
				'meta:_m_text',
				'meta:_m_area',
				'meta:_m_num',
				'meta:_m_date',
				'meta:_m_time',
				'meta:_m_dt',
				'meta:_m_url',
				'meta:_m_email',
				'meta:_m_multi',
			),
			$fired_keys
		);
		self::assertStringContainsString( 'data-hook-key="post_title"', $html );
		self::assertStringContainsString( 'data-hook-key="_m_multi"', $html );
		self::assertStringNotContainsString( 'data-hook-key="post_status"', $html );
		self::assertStringNotContainsString( 'data-hook-key="_m_check"', $html );
		self::assertStringNotContainsString( 'data-hook-key="_m_select"', $html );
		self::assertStringNotContainsString( 'data-hook-key="category"', $html );
		self::assertIsArray( $ai_field_seen );
		self::assertTrue( $ai_field_seen['ai'] ?? false );
		self::assertSame( 'Generate headline.', $ai_field_seen['ai_prompt'] ?? null );
		self::assertSame( '/plugins/my-plugin/prompts/headline.md', $ai_field_seen['ai_prompt_file'] ?? null );
		self::assertSame( array( 'brand-guidelines' ), $ai_field_seen['ai_skills'] ?? null );
	}

	public function test_editor_table_renderer_hides_publish_statuses_without_publish_posts_cap(): void {
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$editor      = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id     = self::factory()->post->create( array( 'post_author' => $contributor, 'post_status' => 'draft' ) );
		$fields      = array(
			array(
				'name'       => 'Status',
				'key'        => 'post_status',
				'type'       => 'select',
				'field_type' => 'post_field',
				'default'    => false,
				'options'    => array( 'publish' => 'Pub', 'draft' => 'Draft', 'pending' => 'Pending', 'private' => 'Private' ),
			),
		);
		$renderer    = new Editor_Table_Renderer();
		$query_args  = array( 'post_type' => 'post', 'post__in' => array( $post_id ), 'post_status' => 'any' );

		wp_set_current_user( $contributor );
		ob_start();
		$renderer->render( new WP_Query( $query_args ), $fields, 1, 100 );
		$contributor_html = (string) ob_get_clean();

		wp_set_current_user( $editor );
		ob_start();
		$renderer->render( new WP_Query( $query_args ), $fields, 1, 100 );
		$editor_html = (string) ob_get_clean();

		self::assertStringContainsString( 'value="draft"', $contributor_html );
		self::assertStringContainsString( 'value="pending"', $contributor_html );
		self::assertStringNotContainsString( 'value="publish"', $contributor_html );
		self::assertStringNotContainsString( 'value="private"', $contributor_html );
		self::assertStringContainsString( 'value="publish"', $editor_html );
		self::assertStringContainsString( 'value="private"', $editor_html );
	}

	public function test_editor_table_renderer_uses_cached_terms_and_lightweight_author_queries(): void {
		$cat_id         = self::factory()->category->create( array( 'name' => 'Cached Cat' ) );
		$listed_author  = self::factory()->user->create( array( 'role' => 'author', 'display_name' => 'Listed Author' ) );
		$missing_author = self::factory()->user->create( array( 'role' => 'author', 'display_name' => 'Missing Beyond Cap' ) );
		$posts          = array();

		for ( $i = 0; $i < 3; $i++ ) {
			$pid = self::factory()->post->create( array( 'post_status' => 'publish', 'post_author' => $missing_author ) );
			wp_set_post_categories( $pid, array( $cat_id ) );
			wp_set_post_tags( $pid, 'cached-tag-' . $i );
			$posts[] = $pid;
		}

		$query    = new WP_Query( array( 'post_type' => 'post', 'post__in' => $posts, 'post_status' => 'publish' ) );
		$renderer = new Editor_Table_Renderer();
		$renderer->get_sorted_taxonomy_terms( 'category' );

		$term_queries    = 0;
		$captured_fields = null;
		$query_spy       = static function ( string $sql ) use ( &$term_queries ): string {
			if ( str_contains( $sql, 'term_relationships' ) ) {
				++$term_queries;
			}
			return $sql;
		};
		$fields_spy      = static function ( \WP_User_Query $user_query ) use ( &$captured_fields ): void {
			$captured_fields = $user_query->query_vars['fields'] ?? null;
		};
		$cap_simulator   = static fn(): array => array( (object) array( 'ID' => (string) $listed_author, 'display_name' => 'Listed Author' ) );

		add_filter( 'query', $query_spy );
		add_action( 'pre_get_users', $fields_spy );
		add_filter( 'users_pre_query', $cap_simulator );

		try {
			ob_start();
			$renderer->render(
				$query,
				array(
					array( 'name' => 'Categories', 'key' => 'category', 'type' => 'taxonomy_hierarchical', 'field_type' => 'taxonomy', 'default' => true ),
					array( 'name' => 'Tags', 'key' => 'post_tag', 'type' => 'taxonomy_flat', 'field_type' => 'taxonomy', 'default' => true ),
					array( 'name' => 'Author', 'key' => 'post_author', 'type' => 'select', 'field_type' => 'post_field', 'default' => false ),
				),
				1,
				100
			);
			$html = (string) ob_get_clean();
		} finally {
			remove_filter( 'query', $query_spy );
			remove_action( 'pre_get_users', $fields_spy );
			remove_filter( 'users_pre_query', $cap_simulator );
		}

		self::assertSame( 0, $term_queries );
		self::assertStringContainsString( 'Cached Cat', $html );
		self::assertStringContainsString( 'cached-tag-0', $html );
		self::assertSame( array( 'ID', 'display_name' ), $captured_fields );
		self::assertMatchesRegularExpression( '/<option[^>]*value="' . $missing_author . '"[^>]*selected[^>]*>Missing Beyond Cap<\/option>/', $html );
		self::assertLessThan( strpos( $html, 'Listed Author' ), strpos( $html, 'Missing Beyond Cap' ) );
	}

	public function test_editor_table_renderer_resets_character_recommendation_cache_between_renders_and_guards_term_cycles(): void {
		$posts    = self::factory()->post->create_many( 3, array( 'post_status' => 'publish' ) );
		$renderer = new Editor_Table_Renderer();
		$fields   = array(
			array(
				'name'                      => 'Title',
				'key'                       => 'post_title',
				'type'                      => 'text',
				'field_type'                => 'post_field',
				'default'                   => true,
				'character_recommendations' => array(
					'optimal' => array( 'label' => '50-60' ),
					'buckets' => array( 'green' => array( array( 'operator' => 'between', 'min' => 50, 'max' => 60 ) ) ),
				),
			),
		);

		ob_start();
		$renderer->render( new WP_Query( array( 'post_type' => 'post', 'post__in' => $posts, 'post_status' => 'publish' ) ), $fields, 1, 100 );
		$first_html = (string) ob_get_clean();
		self::assertSame( 3, substr_count( $first_html, 'data-character-recommendations=' ) );
		self::assertStringContainsString( '50-60', $first_html );

		$fields[0]['character_recommendations']['optimal']['label'] = '40-50';
		ob_start();
		$renderer->render( new WP_Query( array( 'post_type' => 'post', 'post__in' => $posts, 'post_status' => 'publish' ) ), $fields, 1, 100 );
		$second_html = (string) ob_get_clean();
		self::assertStringContainsString( '40-50', $second_html );
		self::assertStringNotContainsString( '50-60', $second_html );

		$terms = array(
			new WP_Term( (object) array( 'term_id' => 1, 'name' => 'Self Cycle', 'parent' => 1 ) ),
			new WP_Term( (object) array( 'term_id' => 2, 'name' => 'Two A', 'parent' => 3 ) ),
			new WP_Term( (object) array( 'term_id' => 3, 'name' => 'Two B', 'parent' => 2 ) ),
			new WP_Term( (object) array( 'term_id' => 10, 'name' => 'Alpha Loop', 'parent' => 12 ) ),
			new WP_Term( (object) array( 'term_id' => 11, 'name' => 'Beta Loop', 'parent' => 10 ) ),
			new WP_Term( (object) array( 'term_id' => 12, 'name' => 'Gamma Loop', 'parent' => 11 ) ),
			new WP_Term( (object) array( 'term_id' => 13, 'name' => 'Leaf Child', 'parent' => 10 ) ),
		);

		$sorted = Editor_Table_Renderer::sort_terms_hierarchically( $terms );
		$ids    = array_map( static fn( array $entry ): int => $entry['term']->term_id, $sorted );
		self::assertCount( 7, $sorted );
		self::assertSameSets( array( 1, 2, 3, 10, 11, 12, 13 ), $ids );
	}
}
