<?php
/**
 * REST API controller for inline field updates and quick view.
 *
 * @package PressWOW\BulkEdit\REST
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\REST;

use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Post_Updater;
use WP_Error;
use WP_Post;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class Update_Controller extends WP_REST_Controller {

	/** @var string */
	protected $namespace = 'pwbulk/v1';

	/** @var string */
	protected $rest_base = 'update';

	public function __construct(
		private readonly Post_Updater $updater,
		private readonly Field_Registry $field_registry
	) {}

	public function register_routes(): void {
		$update_args = Post_Updater::get_update_field_schema();
		foreach ( array( 'post_id', 'field_key', 'field_type', 'value' ) as $key ) {
			$update_args[ $key ]['required'] = true;
		}
		$update_args['operation']['required']          = false;
		$update_args['post_id']['validate_callback']   = 'rest_validate_request_arg';
		$update_args['post_id']['sanitize_callback']   = 'absint';
		$update_args['field_key']['validate_callback'] = 'rest_validate_request_arg';
		$update_args['field_key']['sanitize_callback'] = 'sanitize_text_field';

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_field' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => $update_args,
			)
		);

		register_rest_route(
			$this->namespace,
			'/quick-view/(?P<id>[\d]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_quick_view' ),
				'permission_callback' => array( $this, 'check_quick_view_permission' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	public function check_permission( WP_REST_Request $request ): bool|WP_Error {
		return $this->can_edit_post_param( $request, 'post_id', __( 'You do not have permission to edit this post.', 'presswow-bulkedit' ) );
	}

	public function check_quick_view_permission( WP_REST_Request $request ): bool|WP_Error {
		return $this->can_edit_post_param( $request, 'id', __( 'You do not have permission to view this post.', 'presswow-bulkedit' ) );
	}

	public function update_field( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id    = is_scalar( $request->get_param( 'post_id' ) ) ? absint( $request->get_param( 'post_id' ) ) : 0;
		$field_key  = is_string( $request->get_param( 'field_key' ) ) ? $request->get_param( 'field_key' ) : '';
		$field_type = is_string( $request->get_param( 'field_type' ) ) ? $request->get_param( 'field_type' ) : '';
		$operation  = is_string( $request->get_param( 'operation' ) ) ? $request->get_param( 'operation' ) : 'set';

		$result = $this->updater->update_registered_field( $this->field_registry, $post_id, $field_key, $field_type, $request->get_param( 'value' ), $operation, 'not_found', 'invalid_field' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success'   => true,
				'post_id'   => $post_id,
				'field_key' => $field_key,
			)
		);
	}

	public function get_quick_view( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$raw_id = $request->get_param( 'id' );
		$post   = get_post( is_scalar( $raw_id ) ? absint( $raw_id ) : 0 );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'presswow-bulkedit' ), array( 'status' => 404 ) );
		}

		$content = preg_replace( '/<h[1-6][^>]*>(.*?)<\/h[1-6]>/is', '<strong>$1</strong><br>', $post->post_content ) ?? $post->post_content;
		$content = wp_kses(
			$content,
			array(
				'strong' => array(),
				'br'     => array(),
			)
		);
		$content = trim( preg_replace( '/(\s*<br\s*\/?>\s*){3,}/i', '<br><br>', $content ) ?? $content );

		return new WP_REST_Response(
			array(
				'title'   => $post->post_title,
				'content' => $content,
			)
		);
	}

	private function can_edit_post_param( WP_REST_Request $request, string $param, string $message ): bool|WP_Error {
		$raw = $request->get_param( $param );
		if ( ! current_user_can( 'edit_post', is_scalar( $raw ) ? absint( $raw ) : 0 ) ) {
			return new WP_Error( 'forbidden', $message, array( 'status' => 403 ) );
		}
		return true;
	}
}
