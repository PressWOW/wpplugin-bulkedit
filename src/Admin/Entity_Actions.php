<?php
/**
 * WordPress 7.2 DataViews Entity Actions registration for PressWOW Bulk Edit.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;

/**
 * Registers the additive "Open in Bulk Edit" DataViews entity action.
 */
final class Entity_Actions {

	/**
	 * Script module identifier.
	 */
	public const SCRIPT_MODULE_ID = 'presswow-bulkedit/entity-actions';

	/**
	 * Action identifier.
	 */
	public const ACTION_ID = 'presswow-bulkedit/open-in-bulk-edit';

	/**
	 * Register hooks for the entity action and its script module.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_script_module' ) );
		add_filter( 'script_module_data_' . self::SCRIPT_MODULE_ID, array( $this, 'filter_script_module_data' ) );
		add_action( 'wp_entity_actions_api_init', array( $this, 'register_entity_actions' ) );
	}

	/**
	 * Register the ES module providing DataViews client callbacks on admin requests.
	 *
	 * @return void
	 */
	public function register_script_module(): void {
		if ( ! is_admin() ) {
			return;
		}

		wp_register_script_module(
			self::SCRIPT_MODULE_ID,
			PWBULK_URL . 'assets/js/entity-actions.js',
			array(),
			PWBULK_VERSION
		);
	}

	/**
	 * Provide the Bulk Edit admin URL to the entity action script module.
	 *
	 * @param mixed $data Existing script module data.
	 * @return array<string, mixed>
	 */
	public function filter_script_module_data( mixed $data ): array {
		$result              = is_array( $data ) ? $data : array();
		$result['editorUrl'] = admin_url( 'tools.php?page=pwbulk-editor' );

		return $result;
	}

	/**
	 * Register the "Open in Bulk Edit" DataViews action across UI post types.
	 *
	 * @return void
	 */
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
			wp_register_entity_actions(
				'presswow-bulkedit',
				'postType',
				$post_type,
				array( $definition ),
				self::SCRIPT_MODULE_ID
			);
		}
	}
}
