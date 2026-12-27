<?php
/**
 * Post list integration.
 *
 * Hooks into every public post type's list table to add:
 * - A "Bulk Edit" link in the subsubsub views bar
 * - A "Bulk Edit" option in the bulk actions dropdown
 * - Handler for the bulk action redirect
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;

/**
 * Integrates the bulk editor into WordPress post list tables.
 */
final class Post_List_Integration {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'register_post_type_hooks' ) );
	}

	/**
	 * Register hooks for all post types with a UI.
	 *
	 * @return void
	 */
	public function register_post_type_hooks(): void {
		$post_types = Field_Registry::get_supported_post_type_names();
		unset( $post_types['attachment'] );

		foreach ( $post_types as $post_type ) {
			// Add "Bulk Edit" view link in subsubsub bar.
			add_filter( "views_edit-{$post_type}", array( $this, 'add_bulk_edit_view' ) );

			// Add "Bulk Edit" to bulk actions dropdown.
			add_filter( "bulk_actions-edit-{$post_type}", array( $this, 'add_bulk_action' ) );

			// Handle bulk action redirect.
			add_filter( "handle_bulk_actions-edit-{$post_type}", array( $this, 'handle_bulk_action' ), 10, 3 );
		}

		// Media library uses upload.php with different hook names.
		add_filter( 'views_upload', array( $this, 'add_bulk_edit_view' ) );
		add_filter( 'bulk_actions-upload', array( $this, 'add_bulk_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );
	}

	/**
	 * Add "Bulk Edit" link to the subsubsub views bar.
	 *
	 * @param mixed $views Existing views.
	 * @return array<string, string> Modified views.
	 */
	public function add_bulk_edit_view( mixed $views ): array {
		$views  = is_array( $views ) ? $views : array();
		$screen = get_current_screen();

		if ( ! $screen ) {
			return $views;
		}

		$post_type = $this->get_screen_post_type();

		$url = add_query_arg(
			array(
				'page'        => 'pwbulk-editor',
				'pwbulk_type' => $post_type,
			),
			admin_url( 'tools.php' )
		);

		$views['pwbulk'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			esc_html__( 'Bulk Edit', 'presswow-bulkedit' )
		);

		return $views;
	}

	/**
	 * Add "Bulk Edit (PressWOW)" to the bulk actions dropdown.
	 *
	 * @param mixed $actions Existing bulk actions.
	 * @return array<string, string> Modified bulk actions.
	 */
	public function add_bulk_action( mixed $actions ): array {
		$actions                = is_array( $actions ) ? $actions : array();
		$actions['pwbulk_edit'] = __( 'Bulk Edit (PressWOW)', 'presswow-bulkedit' );
		return $actions;
	}

	/**
	 * Handle the bulk action by redirecting to the editor page with selected post IDs.
	 *
	 * @param mixed $redirect_to The redirect URL.
	 * @param mixed $doaction    The action being performed.
	 * @param mixed $post_ids    The selected post IDs.
	 * @return string Modified redirect URL.
	 */
	public function handle_bulk_action( mixed $redirect_to, mixed $doaction = '', mixed $post_ids = array() ): string {
		$redirect_url = is_string( $redirect_to ) ? $redirect_to : '';

		if ( 'pwbulk_edit' !== $doaction ) {
			return $redirect_url;
		}

		$post_type = $this->get_screen_post_type();
		$ids       = array();

		if ( is_array( $post_ids ) ) {
			foreach ( $post_ids as $post_id ) {
				if ( is_scalar( $post_id ) ) {
					$id = absint( $post_id );
					if ( $id > 0 ) {
						$ids[] = $id;
					}
				}
			}
		}

		return add_query_arg(
			array(
				'page'        => 'pwbulk-editor',
				'pwbulk_type' => $post_type,
				'post_ids'    => implode( ',', $ids ),
			),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * Get the current list table post type.
	 *
	 * @return string Post type slug.
	 */
	private function get_screen_post_type(): string {
		$screen = get_current_screen();

		if ( $screen && '' !== $screen->post_type ) {
			return $screen->post_type;
		}

		if ( $screen && 'upload' === $screen->id ) {
			return 'attachment';
		}

		return 'post';
	}
}
