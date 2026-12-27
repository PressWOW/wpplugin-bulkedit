<?php
/**
 * REST API controller for inline field updates.
 *
 * @package PressWOW\BulkEdit\REST
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\REST;

use PressWOW\BulkEdit\Services\Post_Updater;
use PressWOW\BulkEdit\Services\Field_Registry;
use WP_Post;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

/**
 * Handles AJAX inline saves from the bulk edit table.
 */
final class Update_Controller extends WP_REST_Controller {
	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'pwbulk/v1';

	/**
	 * REST base.
	 *
	 * @var string
	 */
	protected $rest_base = 'update';

	/**
	 * Constructor.
	 *
	 * @param Post_Updater   $updater        The post updater service.
	 * @param Field_Registry $field_registry The field registry service.
	 */
	public function __construct(
		private Post_Updater $updater,
		private Field_Registry $field_registry
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_field' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'post_id'    => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					),
					'field_key'  => array(
						'required'          => true,
						'type'              => 'string',
						'minLength'         => 1,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'field_type' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'post_field', 'taxonomy', 'meta' ),
					),
					'operation'  => array(
						'required' => false,
						'type'     => 'string',
						'enum'     => array( 'set', 'add', 'remove' ),
						'default'  => 'set',
					),
					'value'      => array(
						'required' => true,
						'type'     => array( 'string', 'integer', 'number', 'boolean', 'array', 'null' ),
						'items'    => array(
							'type' => array( 'string', 'integer', 'number', 'boolean', 'null' ),
						),
					),
				),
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

	/**
	 * Check if the current user can edit the post.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return bool|WP_Error True if allowed, WP_Error otherwise.
	 */
	public function check_permission( WP_REST_Request $request ): bool|WP_Error {
		$raw_post_id = $request->get_param( 'post_id' );
		$post_id     = is_scalar( $raw_post_id ) ? absint( $raw_post_id ) : 0;

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error(
				'forbidden',
				__( 'You do not have permission to edit this post.', 'presswow-bulkedit' ),
				403
			);
		}

		return true;
	}

	/**
	 * Update a single field on a single post.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_field( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$raw_post_id    = $request->get_param( 'post_id' );
		$raw_field_key  = $request->get_param( 'field_key' );
		$raw_field_type = $request->get_param( 'field_type' );
		$raw_operation  = $request->get_param( 'operation' );
		$value          = $request->get_param( 'value' );

		$post_id    = is_scalar( $raw_post_id ) ? absint( $raw_post_id ) : 0;
		$field_key  = is_string( $raw_field_key ) ? $raw_field_key : '';
		$field_type = is_string( $raw_field_type ) ? $raw_field_type : '';
		$operation  = is_string( $raw_operation ) ? $raw_operation : 'set';

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return $this->error(
				'not_found',
				__( 'Post not found.', 'presswow-bulkedit' ),
				404
			);
		}

		if ( ! Field_Registry::is_supported_post_type( $post->post_type ) ) {
			return $this->error(
				'invalid_post_type',
				__( 'Invalid or unsupported post type.', 'presswow-bulkedit' ),
				400
			);
		}

		$field_def = $this->field_registry->get_field( $post->post_type, $field_key, $field_type );

		if ( ! $field_def ) {
			return $this->error(
				'invalid_field',
				__( 'Invalid field.', 'presswow-bulkedit' ),
				400
			);
		}

		$result = $this->updater->update( $post_id, $field_key, $field_type, $value, $field_def, $operation );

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

	/**
	 * Check if the current user can view the post for quick view.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return bool|WP_Error True if allowed, WP_Error otherwise.
	 */
	public function check_quick_view_permission( WP_REST_Request $request ): bool|WP_Error {
		$raw_id  = $request->get_param( 'id' );
		$post_id = is_scalar( $raw_id ) ? absint( $raw_id ) : 0;

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error(
				'forbidden',
				__( 'You do not have permission to view this post.', 'presswow-bulkedit' ),
				403
			);
		}

		return true;
	}

	/**
	 * Get post title and sanitized content for quick view.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_quick_view( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$raw_id  = $request->get_param( 'id' );
		$post_id = is_scalar( $raw_id ) ? absint( $raw_id ) : 0;
		$post    = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return $this->error(
				'not_found',
				__( 'Post not found.', 'presswow-bulkedit' ),
				404
			);
		}

		$content = $post->post_content;

		// Replace headline tags with bold text + line break.
		$content = preg_replace(
			'/<h[1-6][^>]*>(.*?)<\/h[1-6]>/is',
			'<strong>$1</strong><br>',
			$content
		) ?? $content;

		// Strip all remaining HTML tags except <strong> and <br>.
		$content = wp_kses(
			$content,
			array(
				'strong' => array(),
				'br'     => array(),
			)
		);

		// Collapse excessive whitespace and normalize line breaks.
		$content = preg_replace( '/(\s*<br\s*\/?>\s*){3,}/i', '<br><br>', $content ) ?? $content;
		$content = trim( $content );

		return new WP_REST_Response(
			array(
				'title'   => $post->post_title,
				'content' => $content,
			)
		);
	}

	/**
	 * Create a REST error response.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param int    $status  HTTP status code.
	 * @return WP_Error
	 */
	protected function error( string $code, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
