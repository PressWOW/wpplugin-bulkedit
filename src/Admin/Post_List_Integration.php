<?php
/**
 * Post list integration.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;

final class Post_List_Integration {

	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'register_post_type_hooks' ) );
	}

	public function register_post_type_hooks(): void {
		$post_types = Field_Registry::get_supported_post_type_names();
		unset( $post_types['attachment'] );

		$screens = array_merge( array_map( static fn( string $pt ): string => "edit-{$pt}", $post_types ), array( 'upload' ) );
		foreach ( $screens as $screen ) {
			add_filter( "views_{$screen}", array( $this, 'add_bulk_edit_view' ) );
			add_filter( "bulk_actions-{$screen}", array( $this, 'add_bulk_action' ) );
			add_filter( "handle_bulk_actions-{$screen}", array( $this, 'handle_bulk_action' ), 10, 3 );
		}
	}

	/** @return array<string, string> */
	public function add_bulk_edit_view( mixed $views ): array {
		$views = is_array( $views ) ? $views : array();
		if ( ! get_current_screen() ) {
			return $views;
		}
		$views['pwbulk'] = sprintf( '<a href="%s">%s</a>', esc_url( $this->editor_url() ), esc_html__( 'Bulk Edit', 'presswow-bulkedit' ) );
		return $views;
	}

	/** @return array<string, string> */
	public function add_bulk_action( mixed $actions ): array {
		$actions                = is_array( $actions ) ? $actions : array();
		$actions['pwbulk_edit'] = __( 'Bulk Edit (PressWOW)', 'presswow-bulkedit' );
		return $actions;
	}

	public function handle_bulk_action( mixed $redirect_to, mixed $doaction = '', mixed $post_ids = array() ): string {
		$redirect_url = is_string( $redirect_to ) ? $redirect_to : '';
		if ( 'pwbulk_edit' !== $doaction ) {
			return $redirect_url;
		}
		$ids = is_array( $post_ids ) ? array_values( array_filter( array_map( static fn( mixed $id ): int => is_scalar( $id ) ? absint( $id ) : 0, $post_ids ) ) ) : array();
		return $this->editor_url( array( 'post_ids' => implode( ',', $ids ) ) );
	}

	/** @param array<string, string> $extra */
	private function editor_url( array $extra = array() ): string {
		$screen    = get_current_screen();
		$post_type = ( $screen && '' !== $screen->post_type ) ? $screen->post_type : ( ( $screen && 'upload' === $screen->id ) ? 'attachment' : 'post' );

		return add_query_arg(
			array_merge(
				array(
					'page'        => 'pwbulk-editor',
					'pwbulk_type' => $post_type,
				),
				$extra
			),
			admin_url( 'tools.php' )
		);
	}
}
