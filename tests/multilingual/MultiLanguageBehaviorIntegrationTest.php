<?php
/** PressWOW Multi-Language implementation of the shared behavior contract. */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Services\MultiLanguage_Language_Source;
use WP_Query;
use WP_REST_Request;

require_once __DIR__ . '/ProviderBehaviorTestCase.php';

final class MultiLanguageBehaviorIntegrationTest extends ProviderBehaviorTestCase {
	private static bool $rest_routes_registered = false;

	protected function configure_linked_provider(): void {
		$this->register_rest_routes();
		$this->add_language( 'en', 'English', 0 );
		$this->add_language( 'de', 'Deutsch', 1 );
		$this->set_default_language( 'en' );
		$this->set_mode( 'linked' );
		self::assertInstanceOf( MultiLanguage_Language_Source::class, $this->source() );
		self::assertFalse( function_exists( 'pll_languages_list' ) );
	}

	protected function reset_provider(): void {
		wp_cache_flush();
	}

	protected function assign_language( int $post_id, string $language ): void {
		if ( 'integrated' === pwmlang_get_post_type_mode( 'page' ) ) {
			clean_post_cache( $post_id );
			return;
		}

		self::assertTrue( pwmlang_set_post_language( $post_id, $language ) );
	}

	protected function link_posts( int $english, int $german ): void {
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

	protected function assert_selected_query_context( WP_Query $query, string $language ): void {
		self::assertSame( $language, $query->get( '_pwmlang_language' ) );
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

	private function set_mode( string $mode ): void {
		$response = $this->rest_mutation(
			'/pwmlang/v1/settings',
			array(
				'action'      => 'set_post_type_mode',
				'object_type' => 'page',
				'mode'        => $mode,
			),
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

	private function register_rest_routes(): void {
		if ( self::$rest_routes_registered ) {
			return;
		}

		do_action( 'rest_api_init', rest_get_server() );
		self::$rest_routes_registered = true;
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
