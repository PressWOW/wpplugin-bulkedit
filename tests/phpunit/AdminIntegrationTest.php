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
use PressWOW\BulkEdit\REST\Update_Controller;
use PressWOW\BulkEdit\Services\Field_Registry;
use WP_Query;
use WP_REST_Request;
use WP_REST_Server;
use WP_Term;
use WP_UnitTestCase;

final class AdminIntegrationTest extends WP_UnitTestCase {
	protected function tearDown(): void {
		$_GET = array();
		wp_dequeue_script( 'pwbulk-editor' );
		wp_deregister_script( 'pwbulk-editor' );
		wp_dequeue_style( 'pwbulk-editor' );
		wp_deregister_style( 'pwbulk-editor' );
		set_current_screen( 'front' );

		parent::tearDown();
	}

	public function test_editor_assets_are_gated_to_the_plugin_screen_and_deferred(): void {
		$page = new Editor_Page( new Field_Registry() );

		$page->enqueue_assets( 'dashboard_page_other' );
		self::assertFalse( wp_script_is( 'pwbulk-editor', 'enqueued' ) );

		$page->enqueue_assets( 'tools_page_pwbulk-editor' );
		self::assertTrue( wp_script_is( 'pwbulk-editor', 'enqueued' ) );
		self::assertTrue( wp_style_is( 'pwbulk-editor', 'enqueued' ) );
		self::assertContains( 'wp-theme', wp_styles()->registered['pwbulk-editor']->deps );
		self::assertSame( 'defer', wp_scripts()->get_data( 'pwbulk-editor', 'strategy' ) );
	}

	public function test_plugin_rest_hooks_do_not_duplicate_editor_admin_hooks(): void {
		global $wp_rest_server;

		set_current_screen( 'front' );

		$plugin            = Plugin::instance();
		$services_property = new \ReflectionProperty( Plugin::class, 'services' );
		$saved_services    = $services_property->getValue( $plugin );
		$saved_server      = $wp_rest_server;

		$unloaded_services = $saved_services;
		unset(
			$unloaded_services['editor_page'],
			$unloaded_services['editor_query'],
			$unloaded_services['editor_table_renderer'],
			$unloaded_services['language_source']
		);
		$services_property->setValue( $plugin, $unloaded_services );

		try {
			$plugin->init();

			self::assertSame( 5, has_action( 'rest_api_init', array( $plugin, 'register_rest_hooks' ) ) );

			$wp_rest_server = new WP_REST_Server();
			do_action( 'rest_api_init', $wp_rest_server );

			self::assertInstanceOf( Update_Controller::class, $plugin->get_service( 'update_controller' ) );
			self::assertNull( $plugin->get_service( 'editor_page' ) );
			self::assertNull( $plugin->get_service( 'language_source' ) );

			$routes = $wp_rest_server->get_routes();
			self::assertArrayHasKey( '/pwbulk/v1/filters', $routes );
			self::assertArrayHasKey( '/pwbulk/v1/update', $routes );
			self::assertArrayHasKey( '/pwbulk/v1/quick-view/(?P<id>[\d]+)', $routes );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
			$filters_response = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/pwbulk/v1/filters' ) );
			self::assertSame( 200, $filters_response->get_status() );

			$editor_page = $plugin->get_service( 'editor_page' );
			self::assertInstanceOf( Editor_Page::class, $editor_page );
			self::assertFalse( has_action( 'admin_menu', array( $editor_page, 'add_menu_page' ) ) );
			self::assertFalse( has_action( 'admin_enqueue_scripts', array( $editor_page, 'enqueue_assets' ) ) );
			self::assertFalse( has_action( 'rest_api_init', array( $editor_page, 'register_rest_routes' ) ) );
		} finally {
			wp_set_current_user( 0 );
			$wp_rest_server = $saved_server;
			$services_property->setValue( $plugin, $saved_services );
		}
	}

	public function test_plugin_init_is_idempotent_and_does_not_load_textdomain(): void {
		set_current_screen( 'front' );

		$reflection = new \ReflectionClass( Plugin::class );
		/** @var Plugin $fresh */
		$fresh = $reflection->newInstanceWithoutConstructor();

		$textdomain_calls = 0;
		$textdomain_spy   = static function ( bool $override ) use ( &$textdomain_calls ): bool {
			++$textdomain_calls;

			return $override;
		};
		add_filter( 'override_load_textdomain', $textdomain_spy );

		try {
			$fresh->init();

			self::assertSame( 5, has_action( 'rest_api_init', array( $fresh, 'register_rest_hooks' ) ) );
			self::assertSame( 0, $textdomain_calls );

			remove_action( 'rest_api_init', array( $fresh, 'register_rest_hooks' ), 5 );
			$fresh->init();

			self::assertFalse( has_action( 'rest_api_init', array( $fresh, 'register_rest_hooks' ) ) );
			self::assertSame( 0, $textdomain_calls );
		} finally {
			remove_filter( 'override_load_textdomain', $textdomain_spy );
			remove_action( 'rest_api_init', array( $fresh, 'register_rest_hooks' ), 5 );
			remove_action( 'wp_abilities_api_categories_init', array( $fresh, 'register_ability_categories' ) );
			remove_action( 'wp_abilities_api_init', array( $fresh, 'register_abilities' ) );
			remove_action( 'init', array( $fresh, 'register_entity_action_script_module' ) );
			remove_filter( 'script_module_data_presswow-bulkedit/entity-actions', array( $fresh, 'filter_entity_action_script_module_data' ) );
			remove_action( 'wp_entity_actions_api_init', array( $fresh, 'register_entity_actions' ) );
		}
	}

	public function test_editor_page_register_hooks_registers_admin_menu_and_assets(): void {
		$page = new Editor_Page( new Field_Registry() );

		$page->register_hooks();

		try {
			self::assertSame( 10, has_action( 'admin_menu', array( $page, 'add_menu_page' ) ) );
			self::assertSame( 10, has_action( 'admin_enqueue_scripts', array( $page, 'enqueue_assets' ) ) );
		} finally {
			remove_action( 'admin_menu', array( $page, 'add_menu_page' ) );
			remove_action( 'admin_enqueue_scripts', array( $page, 'enqueue_assets' ) );
		}
	}

	public function test_post_list_integration_adds_actions_and_redirects_selected_posts(): void {
		$integration = new Post_List_Integration();

		set_current_screen( 'edit-post' );

		$views   = $integration->add_bulk_edit_view( array( 'all' => '<a href="#">All</a>' ) );
		$actions = $integration->add_bulk_action( array() );
		$url     = $integration->handle_bulk_action( admin_url( 'edit.php' ), 'pwbulk_edit', array( 12, 34 ) );
		$query   = array();

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		self::assertArrayHasKey( 'pwbulk', $views );
		self::assertStringContainsString( 'page=pwbulk-editor', $views['pwbulk'] );
		self::assertSame( 'Bulk Edit (PressWOW)', $actions['pwbulk_edit'] );
		self::assertStringContainsString( 'page=pwbulk-editor', $url );
		self::assertStringContainsString( 'pwbulk_type=post', $url );
		self::assertSame( '12,34', $query['post_ids'] );
	}

	public function test_post_list_integration_handles_upload_context_and_ignores_other_actions(): void {
		$integration = new Post_List_Integration();

		set_current_screen( 'upload' );

		$views    = $integration->add_bulk_edit_view( array() );
		$actions  = $integration->add_bulk_action( array( 'delete' => 'Delete permanently' ) );
		$redirect = admin_url( 'upload.php' );
		$bulk_url = $integration->handle_bulk_action( $redirect, 'pwbulk_edit', array( 7, 8 ) );

		self::assertStringContainsString( 'pwbulk_type=attachment', $views['pwbulk'] );
		self::assertSame( 'Delete permanently', $actions['delete'] );
		self::assertSame( 'Bulk Edit (PressWOW)', $actions['pwbulk_edit'] );
		self::assertSame( $redirect, $integration->handle_bulk_action( $redirect, 'delete', array( 1, 2 ) ) );
		self::assertStringContainsString( 'pwbulk_type=attachment', $bulk_url );
		self::assertStringContainsString( 'post_ids=7,8', $bulk_url );
	}

	public function test_post_list_integration_registers_expected_hooks(): void {
		$integration = new Post_List_Integration();

		$integration->register_hooks();
		$integration->register_post_type_hooks();

		self::assertSame( 10, has_action( 'admin_init', array( $integration, 'register_post_type_hooks' ) ) );
		self::assertSame( 10, has_filter( 'views_edit-post', array( $integration, 'add_bulk_edit_view' ) ) );
		self::assertSame( 10, has_filter( 'bulk_actions-edit-post', array( $integration, 'add_bulk_action' ) ) );
		self::assertSame( 10, has_filter( 'handle_bulk_actions-edit-post', array( $integration, 'handle_bulk_action' ) ) );
		self::assertSame( 10, has_filter( 'views_upload', array( $integration, 'add_bulk_edit_view' ) ) );
		self::assertSame( 10, has_filter( 'bulk_actions-upload', array( $integration, 'add_bulk_action' ) ) );
		self::assertSame( 10, has_filter( 'handle_bulk_actions-upload', array( $integration, 'handle_bulk_action' ) ) );

		remove_action( 'admin_init', array( $integration, 'register_post_type_hooks' ) );
		remove_filter( 'views_edit-post', array( $integration, 'add_bulk_edit_view' ) );
		remove_filter( 'bulk_actions-edit-post', array( $integration, 'add_bulk_action' ) );
		remove_filter( 'handle_bulk_actions-edit-post', array( $integration, 'handle_bulk_action' ) );
		remove_filter( 'views_upload', array( $integration, 'add_bulk_edit_view' ) );
		remove_filter( 'bulk_actions-upload', array( $integration, 'add_bulk_action' ) );
		remove_filter( 'handle_bulk_actions-upload', array( $integration, 'handle_bulk_action' ) );
	}

	public function test_editor_page_renders_filters_field_toggle_rows_and_character_recommendations(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Bulk Render Title',
				'post_excerpt' => 'Short excerpt',
			)
		);

		wp_set_current_user( $user_id );
		set_current_screen( 'tools_page_pwbulk-editor' );

		$_GET = array(
			'page'        => 'pwbulk-editor',
			'pwbulk_type' => 'post',
			'post_ids'    => (string) $post_id,
			'fields'      => array( 'post_title', 'post_excerpt' ),
		);

		$page = new Editor_Page( new Field_Registry() );

		ob_start();
		$page->render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Bulk Editor', $html );
		self::assertStringContainsString( 'data-post-id="' . $post_id . '"', $html );
		self::assertStringContainsString( 'data-field-key="post_title"', $html );
		self::assertStringContainsString( 'Bulk Render Title', $html );
		self::assertStringContainsString( 'pwbulk-field-toggle', $html );
		self::assertStringContainsString( 'data-character-recommendations=', $html );
		self::assertStringContainsString( 'pwbulk-character-recommendation', $html );
		self::assertStringNotContainsString( 'id="pwbulk-post-type"', $html );
	}

	public function test_editor_page_renders_filters_and_supported_field_controls(): void {
		$filter = static function ( array $fields ): array {
			$fields[] = array(
				'name'       => 'SEO Text',
				'key'        => '_seo_text',
				'type'       => 'text',
				'field_type' => 'meta',
				'default'    => true,
			);
			$fields[] = array(
				'name'       => 'SEO Notes',
				'key'        => '_seo_notes',
				'type'       => 'textarea',
				'field_type' => 'meta',
				'default'    => true,
			);
			$fields[] = array(
				'name'       => 'SEO Score',
				'key'        => '_seo_score',
				'type'       => 'number',
				'field_type' => 'meta',
				'default'    => true,
			);
			$fields[] = array(
				'name'       => 'Featured',
				'key'        => '_featured',
				'type'       => 'checkbox',
				'field_type' => 'meta',
				'default'    => true,
			);
			$fields[] = array(
				'name'       => 'Canonical',
				'key'        => '_canonical',
				'type'       => 'url',
				'field_type' => 'meta',
				'default'    => true,
			);
			$fields[] = array(
				'name'       => 'Contact',
				'key'        => '_contact',
				'type'       => 'email',
				'field_type' => 'meta',
				'default'    => true,
			);
			$fields[] = array(
				'name'       => 'Intent',
				'key'        => '_intent',
				'type'       => 'select',
				'field_type' => 'meta',
				'default'    => true,
				'options'    => array(
					'learn' => 'Learn',
					'buy'   => 'Buy',
				),
			);
			$fields[] = array(
				'name'        => 'Channels',
				'key'         => '_channels',
				'type'        => 'multi_select',
				'field_type'  => 'meta',
				'default'     => true,
				'empty_label' => 'No channels',
				'operations'  => array( 'set', 'add', 'remove' ),
				'options'     => array(
					'newsletter' => 'Newsletter',
					'social'     => 'Social',
				),
			);

			return $fields;
		};

		$user_id     = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$category_id = self::factory()->category->create( array( 'name' => 'Admin Render Category' ) );
		$post_id     = self::factory()->post->create(
			array(
				'post_title'   => 'Render Every Field',
				'post_content' => 'Content body',
				'post_status'  => 'draft',
				'post_author'  => $user_id,
			)
		);

		wp_set_post_categories( $post_id, array( $category_id ) );
		wp_set_post_tags( $post_id, 'alpha, beta' );
		update_post_meta( $post_id, '_seo_text', 'Meta text' );
		update_post_meta( $post_id, '_seo_notes', "Line one\nLine two" );
		update_post_meta( $post_id, '_seo_score', 93 );
		update_post_meta( $post_id, '_featured', '1' );
		update_post_meta( $post_id, '_canonical', 'https://example.com/post' );
		update_post_meta( $post_id, '_contact', 'editor@example.com' );
		update_post_meta( $post_id, '_intent', 'buy' );
		update_post_meta( $post_id, '_channels', array( 'newsletter' ) );

		add_filter( 'pwbulk_register_fields', $filter );

		try {
			wp_set_current_user( $user_id );
			set_current_screen( 'tools_page_pwbulk-editor' );

			$_GET = array(
				'page'        => 'pwbulk-editor',
				'pwbulk_type' => 'post',
				'fields'      => array(
					'post_title',
					'post_content',
					'post_date',
					'post_status',
					'post_author',
					'post_name',
					'category',
					'post_tag',
					'_seo_text',
					'_seo_notes',
					'_seo_score',
					'_featured',
					'_canonical',
					'_contact',
					'_intent',
					'_channels',
				),
			);

			$page = new Editor_Page( new Field_Registry() );

			ob_start();
			$page->render();
			$html = (string) ob_get_clean();
		} finally {
			remove_filter( 'pwbulk_register_fields', $filter );
		}

		self::assertStringContainsString( 'id="pwbulk-post-type"', $html );
		self::assertStringContainsString( 'id="pwbulk-post-status"', $html );
		self::assertStringContainsString( 'class="pwbulk-filters__select pwbulk-filters__taxonomy-select"', $html );
		self::assertStringContainsString( 'data-field-key="post_status"', $html );
		self::assertStringContainsString( 'data-field-key="post_author"', $html );
		self::assertStringContainsString( 'data-field-key="post_name"', $html );
		self::assertStringContainsString( 'pwbulk-taxonomy-dropdown', $html );
		self::assertStringContainsString( 'pwbulk-field--tags', $html );
		self::assertStringContainsString( 'data-field-key="_seo_text"', $html );
		self::assertStringContainsString( 'data-field-key="_seo_notes"', $html );
		self::assertStringContainsString( 'type="number"', $html );
		self::assertStringContainsString( 'type="checkbox"', $html );
		self::assertStringContainsString( 'type="url"', $html );
		self::assertStringContainsString( 'type="email"', $html );
		self::assertStringContainsString( 'data-field-key="_intent"', $html );
		self::assertStringContainsString( 'pwbulk-multi-select__operation', $html );
		self::assertStringContainsString( 'Add these values', $html );
		self::assertStringContainsString( 'Newsletter', $html );
	}

	public function test_editor_page_renders_no_results_for_empty_filters(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $user_id );
		set_current_screen( 'tools_page_pwbulk-editor' );

		$_GET = array(
			'page'        => 'pwbulk-editor',
			'pwbulk_type' => 'post',
			'post_status' => 'future',
		);

		$page = new Editor_Page( new Field_Registry() );

		ob_start();
		$page->render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'No posts found matching your filters.', $html );
		self::assertStringContainsString( 'pwbulk-no-results', $html );
	}

	public function test_editor_table_renderer_hides_publish_statuses_without_publish_posts_cap(): void {
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$editor      = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id     = self::factory()->post->create(
			array(
				'post_author' => $contributor,
				'post_status' => 'draft',
			)
		);

		$fields = array(
			array(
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
			),
		);

		$renderer = new Editor_Table_Renderer();

		wp_set_current_user( $contributor );
		ob_start();
		$renderer->render(
			new WP_Query(
				array(
					'post_type'   => 'post',
					'post__in'    => array( $post_id ),
					'post_status' => 'any',
				)
			),
			$fields,
			1,
			100
		);
		$contributor_html = (string) ob_get_clean();

		wp_set_current_user( $editor );
		ob_start();
		$renderer->render(
			new WP_Query(
				array(
					'post_type'   => 'post',
					'post__in'    => array( $post_id ),
					'post_status' => 'any',
				)
			),
			$fields,
			1,
			100
		);
		$editor_html = (string) ob_get_clean();
		wp_set_current_user( 0 );

		self::assertStringContainsString( 'value="draft"', $contributor_html );
		self::assertStringContainsString( 'value="pending"', $contributor_html );
		self::assertStringNotContainsString( 'value="publish"', $contributor_html );
		self::assertStringNotContainsString( 'value="private"', $contributor_html );

		self::assertStringContainsString( 'value="publish"', $editor_html );
		self::assertStringContainsString( 'value="private"', $editor_html );
	}

	public function test_editor_table_renderer_uses_cached_get_the_terms_without_n_plus_one_queries(): void {
		$cat_id = self::factory()->category->create( array( 'name' => 'Cached Cat' ) );
		$posts  = array();

		for ( $i = 0; $i < 3; $i++ ) {
			$pid = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			wp_set_post_categories( $pid, array( $cat_id ) );
			wp_set_post_tags( $pid, 'cached-tag-' . $i );
			$posts[] = $pid;
		}

		$query = new WP_Query(
			array(
				'post_type'   => 'post',
				'post__in'    => $posts,
				'post_status' => 'publish',
			)
		);

		$fields = array(
			array(
				'name'       => 'Categories',
				'key'        => 'category',
				'type'       => 'taxonomy_hierarchical',
				'field_type' => 'taxonomy',
				'default'    => true,
			),
			array(
				'name'       => 'Tags',
				'key'        => 'post_tag',
				'type'       => 'taxonomy_flat',
				'field_type' => 'taxonomy',
				'default'    => true,
			),
		);

		$renderer = new Editor_Table_Renderer();
		// Prime the dropdown cache first so only per-row term reads are measured.
		$renderer->get_sorted_taxonomy_terms( 'category' );

		$term_relationship_queries = 0;
		$query_spy                 = static function ( string $sql ) use ( &$term_relationship_queries ): string {
			if ( str_contains( $sql, 'term_relationships' ) ) {
				++$term_relationship_queries;
			}

			return $sql;
		};
		add_filter( 'query', $query_spy );

		try {
			ob_start();
			$renderer->render( $query, $fields, 1, 100 );
			$html = (string) ob_get_clean();
		} finally {
			remove_filter( 'query', $query_spy );
		}

		self::assertSame( 0, $term_relationship_queries );
		self::assertStringContainsString( 'Cached Cat', $html );
		self::assertStringContainsString( 'cached-tag-0', $html );
	}

	public function test_editor_table_renderer_uses_lightweight_author_fields_and_prepends_missing_author(): void {
		$listed_author  = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Listed Author',
			)
		);
		$missing_author = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Missing Beyond Cap',
			)
		);
		$post_id        = self::factory()->post->create(
			array(
				'post_author' => $missing_author,
				'post_status' => 'publish',
			)
		);

		$captured_fields = null;
		$fields_spy      = static function ( \WP_User_Query $user_query ) use ( &$captured_fields ): void {
			$captured_fields = $user_query->query_vars['fields'] ?? null;
		};
		$cap_simulator   = static function () use ( $listed_author ): array {
			return array(
				(object) array(
					'ID'           => (string) $listed_author,
					'display_name' => 'Listed Author',
				),
			);
		};

		add_action( 'pre_get_users', $fields_spy );
		add_filter( 'users_pre_query', $cap_simulator );

		try {
			ob_start();
			( new Editor_Table_Renderer() )->render(
				new WP_Query(
					array(
						'post_type'   => 'post',
						'post__in'    => array( $post_id ),
						'post_status' => 'publish',
					)
				),
				array(
					array(
						'name'       => 'Author',
						'key'        => 'post_author',
						'type'       => 'select',
						'field_type' => 'post_field',
						'default'    => false,
					),
				),
				1,
				100
			);
			$html = (string) ob_get_clean();
		} finally {
			remove_action( 'pre_get_users', $fields_spy );
			remove_filter( 'users_pre_query', $cap_simulator );
		}

		self::assertSame( array( 'ID', 'display_name' ), $captured_fields );
		self::assertMatchesRegularExpression(
			'/<option value="' . $missing_author . '"\s+selected=\'selected\'>Missing Beyond Cap<\/option>/',
			$html
		);
		self::assertStringContainsString( 'Listed Author', $html );
		self::assertLessThan(
			strpos( $html, 'Listed Author' ),
			strpos( $html, 'Missing Beyond Cap' )
		);
	}

	public function test_editor_table_renderer_memoizes_character_recommendation_json_and_resets_between_renders(): void {
		$posts = self::factory()->post->create_many( 3, array( 'post_status' => 'publish' ) );
		$query = new WP_Query(
			array(
				'post_type'   => 'post',
				'post__in'    => $posts,
				'post_status' => 'publish',
			)
		);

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
					'buckets' => array(
						'green' => array( array( 'operator' => 'between', 'min' => 50, 'max' => 60 ) ),
					),
				),
			),
		);

		ob_start();
		$renderer->render( $query, $fields, 1, 100 );
		$first_html = (string) ob_get_clean();

		$attr_cache_prop = new \ReflectionProperty( Editor_Table_Renderer::class, 'character_recommendation_attr_cache' );
		$attr_cache      = $attr_cache_prop->getValue( $renderer );

		self::assertArrayHasKey( 'post_field:post_title', $attr_cache );
		self::assertSame( 3, substr_count( $first_html, 'data-character-recommendations=' ) );
		self::assertStringContainsString( '50-60', $first_html );

		$fields[0]['character_recommendations']['optimal']['label'] = '40-50';
		ob_start();
		$renderer->render(
			new WP_Query(
				array(
					'post_type'   => 'post',
					'post__in'    => $posts,
					'post_status' => 'publish',
				)
			),
			$fields,
			1,
			100
		);
		$second_html = (string) ob_get_clean();

		self::assertStringContainsString( '40-50', $second_html );
	}

	public function test_sort_terms_hierarchically_guards_against_parent_cycles(): void {
		$self_parent = new WP_Term(
			(object) array(
				'term_id' => 1,
				'name'    => 'Self Cycle',
				'parent'  => 1,
			)
		);
		$two_a       = new WP_Term(
			(object) array(
				'term_id' => 2,
				'name'    => 'Two A',
				'parent'  => 3,
			)
		);
		$two_b       = new WP_Term(
			(object) array(
				'term_id' => 3,
				'name'    => 'Two B',
				'parent'  => 2,
			)
		);
		$three_a     = new WP_Term(
			(object) array(
				'term_id' => 10,
				'name'    => 'Alpha Loop',
				'parent'  => 12,
			)
		);
		$three_b     = new WP_Term(
			(object) array(
				'term_id' => 11,
				'name'    => 'Beta Loop',
				'parent'  => 10,
			)
		);
		$three_c     = new WP_Term(
			(object) array(
				'term_id' => 12,
				'name'    => 'Gamma Loop',
				'parent'  => 11,
			)
		);
		$child       = new WP_Term(
			(object) array(
				'term_id' => 13,
				'name'    => 'Leaf Child',
				'parent'  => 10,
			)
		);

		$sorted = Editor_Table_Renderer::sort_terms_hierarchically(
			array( $self_parent, $two_a, $two_b, $three_a, $three_b, $three_c, $child )
		);
		$ids    = array_map( static fn( array $entry ): int => $entry['term']->term_id, $sorted );

		self::assertCount( 7, $sorted );
		self::assertSameSets( array( 1, 2, 3, 10, 11, 12, 13 ), $ids );
	}

	public function test_editor_page_handles_malformed_array_query_params_safely(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		set_current_screen( 'tools_page_pwbulk-editor' );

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

		$page = new Editor_Page( new Field_Registry() );

		ob_start();
		$page->render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Bulk Editor', $html );
		self::assertStringContainsString( 'pwbulk-filters', $html );
	}

	public function test_widened_hook_parameters_and_fse_post_type_exclusions(): void {
		$page = new Editor_Page( new Field_Registry() );
		$page->enqueue_assets( null );
		$page->enqueue_assets( array( 'tools_page_pwbulk-editor' ) );

		self::assertFalse( wp_script_is( 'pwbulk-editor', 'enqueued' ) );

		$integration = new Post_List_Integration();
		self::assertSame( array(), $integration->add_bulk_edit_view( null ) );
		self::assertArrayHasKey( 'pwbulk_edit', $integration->add_bulk_action( null ) );
		self::assertSame( '', $integration->handle_bulk_action( null, null, null ) );

		$supported = Field_Registry::get_supported_post_type_names();
		self::assertArrayNotHasKey( 'wp_block', $supported );
		self::assertArrayNotHasKey( 'wp_navigation', $supported );
		self::assertFalse( Field_Registry::is_supported_post_type( 'wp_block' ) );
		self::assertFalse( Field_Registry::is_supported_post_type( 'wp_navigation' ) );

		$filter_html = $page->get_refreshed_filter_form_html( 'wp_block', '', '' );
		self::assertStringNotContainsString( 'value="wp_block"', $filter_html );
		self::assertStringNotContainsString( 'value="wp_navigation"', $filter_html );
		self::assertMatchesRegularExpression( '/<option value="post"\s+selected/', $filter_html );

		$integration->register_post_type_hooks();
		try {
			self::assertFalse( has_filter( 'views_edit-wp_block', array( $integration, 'add_bulk_edit_view' ) ) );
			self::assertFalse( has_filter( 'views_edit-wp_navigation', array( $integration, 'add_bulk_edit_view' ) ) );
		} finally {
			remove_filter( 'views_edit-post', array( $integration, 'add_bulk_edit_view' ) );
			remove_filter( 'bulk_actions-edit-post', array( $integration, 'add_bulk_action' ) );
			remove_filter( 'handle_bulk_actions-edit-post', array( $integration, 'handle_bulk_action' ) );
			remove_filter( 'views_edit-page', array( $integration, 'add_bulk_edit_view' ) );
			remove_filter( 'bulk_actions-edit-page', array( $integration, 'add_bulk_action' ) );
			remove_filter( 'handle_bulk_actions-edit-page', array( $integration, 'handle_bulk_action' ) );
			remove_filter( 'views_upload', array( $integration, 'add_bulk_edit_view' ) );
			remove_filter( 'bulk_actions-upload', array( $integration, 'add_bulk_action' ) );
			remove_filter( 'handle_bulk_actions-upload', array( $integration, 'handle_bulk_action' ) );
		}
	}
}
