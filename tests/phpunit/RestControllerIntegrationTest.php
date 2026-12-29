<?php
/**
 * REST controller integration tests.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_UnitTestCase;

final class RestControllerIntegrationTest extends WP_UnitTestCase {
	private WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;

		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;

		do_action( 'rest_api_init' );
	}

	public function tear_down(): void {
		global $wp_rest_server;

		wp_set_current_user( 0 );
		$wp_rest_server = null;

		parent::tear_down();
	}

	private function dispatch_update( array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$request->set_body_params( $params );

		return $this->server->dispatch( $request );
	}

	public function test_update_endpoint_enforces_edit_capability_and_missing_post_rejection(): void {
		$owner_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id  = self::factory()->post->create( array( 'post_author' => $owner_id ) );
		$payload  = array(
			'post_id'    => $post_id,
			'field_key'  => 'post_title',
			'field_type' => 'post_field',
			'value'      => 'Forbidden Title',
		);

		// Unauthenticated, subscriber, and another author are all denied.
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ), $other_id ) as $user_id ) {
			wp_set_current_user( $user_id );
			$denied = $this->dispatch_update( $payload );
			self::assertContains( $denied->get_status(), array( 401, 403 ) );
			self::assertSame( 'forbidden', $denied->as_error()->get_error_code() );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$missing = $this->dispatch_update( array_merge( $payload, array( 'post_id' => 999999 ) ) );
		self::assertSame( 403, $missing->get_status() );
		self::assertSame( 'forbidden', $missing->as_error()->get_error_code() );
	}

	public function test_update_endpoint_changes_registered_fields_only_and_preserves_json_backslashes(): void {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Before REST' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$json_request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$json_request->set_header( 'Content-Type', 'application/json' );
		$json_request->set_body(
			(string) wp_json_encode(
				array(
					'post_id'    => $post_id,
					'field_key'  => 'post_title',
					'field_type' => 'post_field',
					'value'      => 'After C:\REST\\Path',
				)
			)
		);
		$valid = $this->server->dispatch( $json_request );
		self::assertSame( 200, $valid->get_status() );
		self::assertTrue( $valid->get_data()['success'] );
		self::assertSame( 'After C:\REST\\Path', get_post( $post_id )->post_title );

		$invalid = $this->dispatch_update(
			array(
				'post_id'    => $post_id,
				'field_key'  => '_unregistered_meta',
				'field_type' => 'meta',
				'value'      => 'Nope',
			)
		);
		self::assertSame( 400, $invalid->get_status() );
		self::assertSame( 'invalid_field', $invalid->as_error()->get_error_code() );
		self::assertSame( '', get_post_meta( $post_id, '_unregistered_meta', true ) );
	}

	public function test_update_endpoint_applies_registered_multi_select_operations(): void {
		$field_filter = static function ( array $fields ): array {
			$fields[] = array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => true,
				'operations' => array( 'set', 'add', 'remove' ),
				'options'    => array(
					'newsletter' => 'Newsletter',
					'social'     => 'Social',
					'search'     => 'Search',
				),
			);

			return $fields;
		};

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_channels', array( 'newsletter', 'social' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		add_filter( 'pwbulk_register_fields', $field_filter );

		try {
			$response = $this->dispatch_update(
				array(
					'post_id'    => $post_id,
					'field_key'  => '_channels',
					'field_type' => 'meta',
					'value'      => array( 'social', 'search' ),
					'operation'  => 'remove',
				)
			);
		} finally {
			remove_filter( 'pwbulk_register_fields', $field_filter );
		}

		self::assertSame( 200, $response->get_status() );
		self::assertTrue( $response->get_data()['success'] );
		self::assertSame( array( 'newsletter' ), get_post_meta( $post_id, '_channels', true ) );
	}

	public function test_update_endpoint_rejects_excluded_fse_post_types_and_invalid_schemas(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$block_id = self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_title'  => 'Reusable Block',
				'post_status' => 'publish',
			)
		);

		$cases = array(
			array(
				array( 'post_id' => $block_id, 'field_key' => 'post_title', 'field_type' => 'post_field', 'value' => 'Changed' ),
				'invalid_post_type',
			),
			array(
				array( 'post_id' => 0, 'field_key' => 'post_title', 'field_type' => 'post_field', 'value' => 'Title' ),
				'rest_invalid_param',
			),
			array(
				array( 'post_id' => $block_id, 'field_key' => '', 'field_type' => 'post_field', 'value' => 'Title' ),
				'rest_invalid_param',
			),
			array(
				array( 'post_id' => $block_id, 'field_key' => 'post_title', 'field_type' => 'post_field', 'value' => array( 'nested' => array( 'bad' => true ) ) ),
				'rest_invalid_param',
			),
		);

		foreach ( $cases as [$params, $expected_code] ) {
			$response = $this->dispatch_update( $params );
			self::assertSame( 400, $response->get_status() );
			self::assertSame( $expected_code, $response->as_error()->get_error_code() );
		}
	}

	public function test_quick_view_enforces_edit_permission_and_returns_sanitized_preview(): void {
		$owner_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id  = self::factory()->post->create(
			array(
				'post_author'  => $owner_id,
				'post_title'   => 'Quick View Post',
				'post_content' => '<h2 class="lead">Intro</h2><script>alert("x")</script><br><br><br><p>Body <strong>bold</strong></p>',
			)
		);

		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ), $other_id ) as $user_id ) {
			wp_set_current_user( $user_id );
			$forbidden = $this->server->dispatch( new WP_REST_Request( 'GET', '/pwbulk/v1/quick-view/' . $post_id ) );
			self::assertContains( $forbidden->get_status(), array( 401, 403 ) );
			self::assertSame( 'forbidden', $forbidden->as_error()->get_error_code() );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$missing = $this->server->dispatch( new WP_REST_Request( 'GET', '/pwbulk/v1/quick-view/999999' ) );
		self::assertSame( 403, $missing->get_status() );
		self::assertSame( 'forbidden', $missing->as_error()->get_error_code() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/pwbulk/v1/quick-view/' . $post_id ) );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertSame( 'Quick View Post', $data['title'] );
		self::assertStringContainsString( '<strong>Intro</strong><br>', $data['content'] );
		self::assertStringContainsString( '<strong>bold</strong>', $data['content'] );
		self::assertStringNotContainsString( '<script>', $data['content'] );
		self::assertStringNotContainsString( '<p>', $data['content'] );
		self::assertStringNotContainsString( '<br><br><br>', $data['content'] );
	}

	public function test_filters_endpoint_enforces_edit_posts_and_returns_refreshed_markup(): void {
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			self::assertContains( $this->server->dispatch( new WP_REST_Request( 'GET', '/pwbulk/v1/filters' ) )->get_status(), array( 401, 403 ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new WP_REST_Request( 'GET', '/pwbulk/v1/filters' );
		$request->set_param( 'pwbulk_type', 'page' );
		$request->set_param( 'post_status', 'draft' );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertArrayHasKey( 'html', $data );
		self::assertMatchesRegularExpression( '/<option[^>]*value="page"[^>]*selected/', $data['html'] );
		self::assertStringContainsString( 'name="pwbulk_parent"', $data['html'] );
		self::assertMatchesRegularExpression( '/<option[^>]*value="draft"[^>]*selected/', $data['html'] );
		self::assertStringNotContainsString( 'name="fields[]"', $data['html'] );
	}
}
