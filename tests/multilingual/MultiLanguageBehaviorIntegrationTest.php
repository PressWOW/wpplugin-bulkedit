<?php
/**
 * Integration tests for PressWOW Multi-Language provider behavior.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Admin\Editor_Page;
use PressWOW\BulkEdit\Admin\Editor_Query;
use PressWOW\BulkEdit\Plugin;
use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Language_Source;
use PressWOW\BulkEdit\Services\MultiLanguage_Language_Source;
use WP_Query;
use WP_REST_Request;
use WP_UnitTestCase;

final class MultiLanguageBehaviorIntegrationTest extends WP_UnitTestCase {
	private static bool $rest_routes_registered = false;

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'tools_page_pwbulk-editor' );

		if ( ! self::$rest_routes_registered ) {
			do_action( 'rest_api_init', rest_get_server() );
			self::$rest_routes_registered = true;
		}

		$this->add_language( 'en', 'English', 0 );
		$this->add_language( 'de', 'Deutsch', 1 );
		$this->set_default_language( 'en' );
		$this->set_mode( 'linked' );

		self::assertInstanceOf( MultiLanguage_Language_Source::class, $this->source() );
	}

	public function tear_down(): void {
		wp_cache_flush();
		wp_set_current_user( 0 );
		set_current_screen( 'front' );

		parent::tear_down();
	}

	public function test_selected_language_returns_only_matching_records_and_renders_language_dropdown(): void {
		$english = $this->page( 'English', 'en' );
		$german  = $this->page( 'German', 'de' );

		$query = $this->query( 'de', '' );
		$ids   = wp_list_pluck( $query->posts, 'ID' );

		self::assertContains( $german, $ids );
		self::assertNotContains( $english, $ids );

		$html = ( new Editor_Page( new Field_Registry(), new Editor_Query( $this->source() ) ) )
			->get_refreshed_filter_form_html( 'page', '', 'de' );
		self::assertStringContainsString( 'name="pwbulk_lang"', $html );
		self::assertStringContainsString( 'value="en"', $html );
		self::assertMatchesRegularExpression( '/<option[^>]*value="de"[^>]*selected/', $html );
	}

	public function test_authorized_all_languages_returns_every_linked_record(): void {
		$english = $this->page( 'English', 'en' );
		$german  = $this->page( 'German', 'de' );

		$query = $this->query( 'all', '' );

		self::assertSameSets( array( $english, $german ), wp_list_pluck( $query->posts, 'ID' ) );
	}

	public function test_linked_parent_expands_to_translated_parent_records(): void {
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

	public function test_ungrouped_record_stays_single_under_selected_language(): void {
		$post_id = $this->page( 'Single record', 'de' );

		$query = $this->query( 'de', '' );

		self::assertSame( array( $post_id ), wp_list_pluck( $query->posts, 'ID' ) );
		self::assertSame( array( $post_id ), $this->source()->get_post_translation_ids( $post_id ) );
	}

	public function test_unauthorized_all_language_query_returns_zero_records(): void {
		$this->page( 'English', 'en' );
		$this->page( 'German', 'de' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$query = $this->query( 'all', '' );

		self::assertSame( array(), $query->posts );
		self::assertSame( array( 0 ), $query->query['post__in'] );
	}

	public function test_integrated_mode_keeps_one_record_inside_explicit_language_context(): void {
		$this->set_mode( 'integrated' );
		$post_id  = $this->page( 'Integrated record', 'de' );
		$observed = array();
		$watcher  = static function ( array $posts, WP_Query $wp_query ) use ( &$observed ): array {
			if ( 'page' === $wp_query->get( 'post_type' ) ) {
				$observed[] = pwmlang_get_current_language();
			}

			return $posts;
		};

		add_filter( 'posts_results', $watcher, 10, 2 );
		try {
			$query = $this->query( 'de', '' );
		} finally {
			remove_filter( 'posts_results', $watcher, 10 );
		}

		self::assertContains( 'de', $observed );
		self::assertSame( array( $post_id ), wp_list_pluck( $query->posts, 'ID' ) );
		self::assertSame( array( $post_id ), $this->source()->get_post_translation_ids( $post_id ) );
	}

	public function test_off_mode_keeps_an_ordinary_single_record(): void {
		$this->set_mode( 'off' );
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Off-mode record',
			)
		);

		$query = $this->query( 'de', '' );

		self::assertSame( 'off', pwmlang_get_post_type_mode( 'page' ) );
		self::assertContains( $post_id, wp_list_pluck( $query->posts, 'ID' ) );
		self::assertSame( array( $post_id ), $this->source()->get_post_translation_ids( $post_id ) );
	}

	private function source(): Language_Source {
		return Plugin::create_language_source();
	}

	private function page( string $title, string $language, int $parent = 0 ): int {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);

		if ( 'integrated' === pwmlang_get_post_type_mode( 'page' ) ) {
			clean_post_cache( $post_id );
		} else {
			self::assertTrue( pwmlang_set_post_language( $post_id, $language ) );
		}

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

	private function query( string $language, string $parent ): WP_Query {
		return ( new Editor_Query( $this->source() ) )->query_posts( 'page', array(), '', '', '', '', $language, $parent, 1, 100 );
	}

	private function link_posts( int $english, int $german ): void {
		$response = $this->rest_mutation(
			'/pwmlang/v1/translations/post/' . $english . '/link',
			array(
				'target_id' => $german,
				'language'  => 'de',
			)
		);

		self::assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		self::assertSame( $german, pwmlang_get_post_translation( $english, 'de' ) );
	}

	private function set_mode( string $mode ): void {
		$response = $this->rest_mutation(
			'/pwmlang/v1/settings',
			array(
				'action'      => 'set_post_type_mode',
				'object_type' => 'page',
				'mode'        => $mode,
			)
		);

		self::assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		self::assertSame( $mode, $response['data']['post_type_modes']['page'] ?? 'off' );
	}

	private function add_language( string $code, string $name, int $position ): void {
		$response = $this->rest_mutation(
			'/pwmlang/v1/settings',
			array(
				'action'   => 'add_language',
				'language' => array(
					'code'        => $code,
					'locale'      => 'en' === $code ? 'en_US' : 'de_DE',
					'name'        => $name,
					'native_name' => $name,
					'direction'   => 'ltr',
					'position'    => $position,
					'active'      => true,
					'flag'        => 'en' === $code ? 'gb' : 'ch',
				),
			)
		);

		self::assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
	}

	private function set_default_language( string $code ): void {
		$response = $this->rest_mutation(
			'/pwmlang/v1/settings',
			array(
				'action' => 'set_default',
				'code'   => $code,
			)
		);

		self::assertSame( 200, $response['status'], wp_json_encode( $response['data'] ) );
		self::assertSame( $code, $response['data']['default_language'] );
	}

	/**
	 * Dispatch one documented provider mutation.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 * @return array{status:int,data:mixed}
	 */
	private function rest_mutation( string $route, array $params ): array {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body_params( $params );
		$response = rest_do_request( $request );

		return array(
			'status' => $response->get_status(),
			'data'   => $response->get_data(),
		);
	}
}
