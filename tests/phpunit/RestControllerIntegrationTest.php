<?php
/**
 * REST controller integration tests.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

final class RestControllerIntegrationTest extends WP_UnitTestCase {
	private WP_REST_Server $server;

	protected function setUp(): void {
		parent::setUp();

		global $wp_rest_server;

		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;

		do_action( 'rest_api_init' );
	}

	protected function tearDown(): void {
		global $wp_rest_server;

		$wp_rest_server = null;

		parent::tearDown();
	}

	public function test_update_endpoint_requires_post_edit_capability(): void {
		$post_id = self::factory()->post->create();
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$request->set_body_params(
			array(
				'post_id'    => $post_id,
				'field_key'  => 'post_title',
				'field_type' => 'post_field',
				'value'      => 'Forbidden Title',
			)
		);

		$response = $this->server->dispatch( $request );

		self::assertSame( 403, $response->get_status() );
		self::assertSame( 'forbidden', $response->as_error()->get_error_code() );
	}

	public function test_update_endpoint_changes_registered_fields_only(): void {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Before REST' ) );
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $user_id );

		$valid_request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$valid_request->set_body_params(
			array(
				'post_id'    => $post_id,
				'field_key'  => 'post_title',
				'field_type' => 'post_field',
				'value'      => 'After REST',
			)
		);

		$valid_response = $this->server->dispatch( $valid_request );
		$valid_data     = $valid_response->get_data();

		self::assertSame( 200, $valid_response->get_status() );
		self::assertTrue( $valid_data['success'] );
		self::assertSame( 'After REST', get_post( $post_id )->post_title );

		$invalid_request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$invalid_request->set_body_params(
			array(
				'post_id'    => $post_id,
				'field_key'  => '_unregistered_meta',
				'field_type' => 'meta',
				'value'      => 'Nope',
			)
		);

		$invalid_response = $this->server->dispatch( $invalid_request );

		self::assertSame( 400, $invalid_response->get_status() );
		self::assertSame( 'invalid_field', $invalid_response->as_error()->get_error_code() );
		self::assertSame( '', get_post_meta( $post_id, '_unregistered_meta', true ) );
	}

	public function test_quick_view_returns_sanitized_preview_content(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Quick View Post',
				'post_content' => '<h2>Intro</h2><script>alert("x")</script><p>Body <strong>bold</strong></p>',
			)
		);
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $user_id );

		$request  = new WP_REST_Request( 'GET', '/pwbulk/v1/quick-view/' . $post_id );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertSame( 'Quick View Post', $data['title'] );
		self::assertStringContainsString( '<strong>Intro</strong><br>', $data['content'] );
		self::assertStringContainsString( '<strong>bold</strong>', $data['content'] );
		self::assertStringNotContainsString( '<script>', $data['content'] );
		self::assertStringNotContainsString( '<p>', $data['content'] );
	}

	public function test_update_endpoint_rejects_missing_posts_before_callback_when_the_user_cannot_edit_them(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$request->set_body_params(
			array(
				'post_id'    => 999999,
				'field_key'  => 'post_title',
				'field_type' => 'post_field',
				'value'      => 'Missing',
			)
		);

		$response = $this->server->dispatch( $request );

		self::assertSame( 403, $response->get_status() );
		self::assertSame( 'forbidden', $response->as_error()->get_error_code() );
	}

	public function test_update_endpoint_applies_registered_multi_select_operations(): void {
		$field_filter = static function ( array $fields ): array {
			$fields[] = array(
				'name'       => 'Channels',
				'key'        => '_channels',
				'type'       => 'multi_select',
				'field_type' => 'meta',
				'default'    => true,
				'options'    => array(
					'newsletter' => 'Newsletter',
					'social'     => 'Social',
					'search'     => 'Search',
				),
			);

			return $fields;
		};

		$post_id = self::factory()->post->create();
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		update_post_meta( $post_id, '_channels', array( 'newsletter', 'social' ) );
		wp_set_current_user( $user_id );
		add_filter( 'pwbulk_register_fields', $field_filter );

		try {
			$request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
			$request->set_body_params(
				array(
					'post_id'    => $post_id,
					'field_key'  => '_channels',
					'field_type' => 'meta',
					'value'      => array( 'social', 'search' ),
					'operation'  => 'remove',
				)
			);

			$response = $this->server->dispatch( $request );
			$data     = $response->get_data();
		} finally {
			remove_filter( 'pwbulk_register_fields', $field_filter );
		}

		self::assertSame( 200, $response->get_status() );
		self::assertTrue( $data['success'] );
		self::assertSame( array( 'newsletter' ), get_post_meta( $post_id, '_channels', true ) );
	}

	public function test_quick_view_requires_edit_permission_and_existing_post(): void {
		$post_id = self::factory()->post->create();
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		wp_set_current_user( $user_id );

		$forbidden_request  = new WP_REST_Request( 'GET', '/pwbulk/v1/quick-view/' . $post_id );
		$forbidden_response = $this->server->dispatch( $forbidden_request );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$missing_request  = new WP_REST_Request( 'GET', '/pwbulk/v1/quick-view/999999' );
		$missing_response = $this->server->dispatch( $missing_request );

		self::assertSame( 403, $forbidden_response->get_status() );
		self::assertSame( 'forbidden', $forbidden_response->as_error()->get_error_code() );
		self::assertSame( 403, $missing_response->get_status() );
		self::assertSame( 'forbidden', $missing_response->as_error()->get_error_code() );
	}

	public function test_filters_endpoint_requires_edit_posts_capability(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		wp_set_current_user( $user_id );

		$request  = new WP_REST_Request( 'GET', '/pwbulk/v1/filters' );
		$response = $this->server->dispatch( $request );

		self::assertSame( 403, $response->get_status() );
	}

	public function test_filters_endpoint_returns_refreshed_filter_row_for_post_type(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'GET', '/pwbulk/v1/filters' );
		$request->set_param( 'pwbulk_type', 'page' );
		$request->set_param( 'post_status', 'draft' );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertArrayHasKey( 'html', $data );

		// The form targets the page type and exposes the hierarchical parent filter.
		self::assertMatchesRegularExpression( '/<option value="page"\s+selected/', $data['html'] );
		self::assertStringContainsString( 'name="pwbulk_parent"', $data['html'] );

		// Universal status carries over; the column selection resets (no fields[]).
		self::assertMatchesRegularExpression( "/value=\"draft\"\s+selected='selected'/", $data['html'] );
		self::assertStringNotContainsString( 'name="fields[]"', $data['html'] );
	}

	public function test_update_endpoint_rejects_excluded_fse_post_types_and_invalid_schemas(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$block_id = self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_title'  => 'Reusable Block',
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $admin_id );

		$fse_request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$fse_request->set_body_params(
			array(
				'post_id'    => $block_id,
				'field_key'  => 'post_title',
				'field_type' => 'post_field',
				'value'      => 'Changed Block',
			)
		);
		$fse_response = $this->server->dispatch( $fse_request );

		self::assertSame( 400, $fse_response->get_status() );
		self::assertSame( 'invalid_post_type', $fse_response->as_error()->get_error_code() );

		$bad_id_request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$bad_id_request->set_body_params(
			array(
				'post_id'    => 0,
				'field_key'  => 'post_title',
				'field_type' => 'post_field',
				'value'      => 'Title',
			)
		);
		$bad_id_response = $this->server->dispatch( $bad_id_request );

		self::assertSame( 400, $bad_id_response->get_status() );
		self::assertSame( 'rest_invalid_param', $bad_id_response->as_error()->get_error_code() );

		$routes          = $this->server->get_routes();
		$post_id_schema  = $routes['/pwbulk/v1/update'][0]['args']['post_id'];
		$schema_mismatch = rest_validate_value_from_schema( 0, $post_id_schema, 'post_id' );
		self::assertWPError( $schema_mismatch );
		self::assertSame( 'rest_out_of_bounds', $schema_mismatch->get_error_code() );

		$empty_key_request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$empty_key_request->set_body_params(
			array(
				'post_id'    => $block_id,
				'field_key'  => '',
				'field_type' => 'post_field',
				'value'      => 'Title',
			)
		);
		$empty_key_response = $this->server->dispatch( $empty_key_request );

		self::assertSame( 400, $empty_key_response->get_status() );
		self::assertSame( 'rest_invalid_param', $empty_key_response->as_error()->get_error_code() );

		$nested_value_request = new WP_REST_Request( 'POST', '/pwbulk/v1/update' );
		$nested_value_request->set_body_params(
			array(
				'post_id'    => $block_id,
				'field_key'  => 'post_title',
				'field_type' => 'post_field',
				'value'      => array( 'nested' => array( 'bad' => true ) ),
			)
		);
		$nested_value_response = $this->server->dispatch( $nested_value_request );

		self::assertSame( 400, $nested_value_response->get_status() );
		self::assertSame( 'rest_invalid_param', $nested_value_response->as_error()->get_error_code() );
	}
}
