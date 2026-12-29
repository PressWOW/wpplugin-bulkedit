<?php
/**
 * WordPress 7.2 DataViews Entity Actions registration for PressWOW Bulk Edit.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;

final class Entity_Actions {

	public const SCRIPT_MODULE_ID = 'presswow-bulkedit/entity-actions';
	public const ACTION_ID        = 'presswow-bulkedit/open-in-bulk-edit';

	public function register_script_module(): void {
		if ( is_admin() ) {
			wp_register_script_module( self::SCRIPT_MODULE_ID, PWBULK_URL . 'assets/js/entity-actions.js', array(), PWBULK_VERSION );
		}
	}

	/** @return array<string, mixed> */
	public function filter_script_module_data( mixed $data ): array {
		$result              = is_array( $data ) ? $data : array();
		$result['editorUrl'] = admin_url( 'tools.php?page=pwbulk-editor' );
		return $result;
	}

	public function register_entity_actions(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$definition = array(
			'id'           => self::ACTION_ID,
			'label'        => __( 'Open in Bulk Edit', 'presswow-bulkedit' ),
			'supportsBulk' => true,
		);
		foreach ( array_values( Field_Registry::get_supported_post_type_names() ) as $post_type ) {
			wp_register_entity_actions( 'presswow-bulkedit', 'postType', $post_type, array( $definition ), self::SCRIPT_MODULE_ID );
		}
	}
}
