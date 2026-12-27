<?php
/**
 * Integration tests for WordPress 7.2 Abilities API and Entity Actions.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Abilities\Abilities_Registrar;
use PressWOW\BulkEdit\Admin\Entity_Actions;
use PressWOW\BulkEdit\Plugin;
use WP_Error;
use WP_UnitTestCase;

final class AbilitiesAndEntityActionsIntegrationTest extends WP_UnitTestCase {

	private int $editor_id     = 0;
	private int $author_id     = 0;
	private int $other_user_id = 0;
	private int $subscriber_id = 0;

	public function set_up(): void {
		parent::set_up();

		$this->editor_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->author_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->other_user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$this->subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		Plugin::instance()->init();
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_bulkedit_abilities_are_registered_and_public_in_rest(): void {
		self::assertTrue( wp_has_ability_category( 'presswow-bulkedit' ) );

		$list_ability   = wp_get_ability( 'presswow-bulkedit/list-fields' );
		$update_ability = wp_get_ability( 'presswow-bulkedit/update-field' );

		self::assertNotNull( $list_ability );
		self::assertNotNull( $update_ability );

		$list_meta   = $list_ability->get_meta();
		$update_meta = $update_ability->get_meta();

		self::assertTrue( $list_meta['public'] ?? false );
		self::assertTrue( $list_meta['show_in_rest'] ?? false );
		self::assertTrue( $update_meta['public'] ?? false );
		self::assertTrue( $update_meta['show_in_rest'] ?? false );
	}

	public function test_list_fields_ability_enforces_edit_posts_and_strips_callable_validators(): void {
		$ability = wp_get_ability( 'presswow-bulkedit/list-fields' );
		self::assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		self::assertInstanceOf( WP_Error::class, $ability->execute( array( 'post_type' => 'post' ) ) );

		$filter = static function ( array $fields ): array {
			$fields[] = array(
				'name'       => 'Custom Meta',
				'key'        => '_pwbulk_custom',
				'type'       => 'text',
				'field_type' => 'meta',
				'default'    => false,
				'validate'   => static fn(): bool => true,
			);

			return $fields;
		};
		add_filter( 'pwbulk_register_fields', $filter );

		try {
			wp_set_current_user( $this->editor_id );
			$result = $ability->execute( array( 'post_type' => 'post' ) );
		} finally {
			remove_filter( 'pwbulk_register_fields', $filter );
		}

		self::assertIsArray( $result );
		self::assertSame( 'post', $result['post_type'] );
		self::assertNotEmpty( $result['fields'] );

		foreach ( $result['fields'] as $field ) {
			self::assertArrayNotHasKey( 'validate', $field );
		}
	}

	public function test_update_field_ability_checks_per_post_permissions_and_persists_changes(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $this->other_user_id,
				'post_title'  => 'Original Bulk Title',
			)
		);

		$ability = wp_get_ability( 'presswow-bulkedit/update-field' );
		self::assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		self::assertInstanceOf(
			WP_Error::class,
			$ability->execute(
				array(
					'post_id'    => $post_id,
					'field_key'  => 'post_title',
					'field_type' => 'post_field',
					'value'      => 'Blocked Title',
				)
			)
		);

		wp_set_current_user( $this->author_id );
		self::assertInstanceOf(
			WP_Error::class,
			$ability->execute(
				array(
					'post_id'    => $post_id,
					'field_key'  => 'post_title',
					'field_type' => 'post_field',
					'value'      => 'Cross-author Blocked',
				)
			)
		);

		wp_set_current_user( $this->editor_id );
		$result = $ability->execute(
			array(
				'post_id'    => $post_id,
				'field_key'  => 'post_title',
				'field_type' => 'post_field',
				'value'      => 'Updated Via Ability',
			)
		);

		self::assertIsArray( $result );
		self::assertSame( $post_id, $result['post_id'] );
		self::assertSame( 'post_title', $result['field_key'] );
		self::assertSame( 'post_field', $result['field_type'] );
		self::assertTrue( $result['updated'] );
		self::assertSame( 'Updated Via Ability', get_the_title( $post_id ) );
	}

	public function test_entity_action_is_registered_for_editable_users_with_script_module(): void {
		wp_set_current_user( $this->editor_id );

		do_action( 'init' );

		$actions = wp_get_registered_entity_actions( 'postType', 'post' );
		$ids     = array_column( $actions, 'id' );

		self::assertContains( Entity_Actions::ACTION_ID, $ids );

		$modules    = wp_get_registered_entity_action_modules( 'postType', 'post' );
		$module_ids = array_column( $modules, 'id' );

		self::assertContains( Entity_Actions::SCRIPT_MODULE_ID, $module_ids );

		$data = apply_filters( 'script_module_data_' . Entity_Actions::SCRIPT_MODULE_ID, array() );
		self::assertArrayHasKey( 'editorUrl', $data );
		self::assertStringContainsString( 'tools.php?page=pwbulk-editor', $data['editorUrl'] );
	}

	public function test_register_categories_is_static_and_does_not_instantiate_registrar(): void {
		$method = new \ReflectionMethod( Abilities_Registrar::class, 'register_categories' );
		self::assertTrue( $method->isStatic() );

		$plugin            = Plugin::instance();
		$services_property = new \ReflectionProperty( Plugin::class, 'services' );
		$saved_services    = $services_property->getValue( $plugin );

		$registry_property = new \ReflectionProperty( \WP_Ability_Categories_Registry::class, 'instance' );
		$saved_registry    = $registry_property->getValue();

		$unloaded_services = $saved_services;
		unset( $unloaded_services['abilities_registrar'] );
		$services_property->setValue( $plugin, $unloaded_services );
		$registry_property->setValue( null, null );

		try {
			self::assertTrue( wp_has_ability_category( 'presswow-bulkedit' ) );
			self::assertNull( $plugin->get_service( 'abilities_registrar' ) );
		} finally {
			$registry_property->setValue( null, $saved_registry );
			$services_property->setValue( $plugin, $saved_services );
		}
	}

	public function test_entity_action_script_module_is_gated_to_admin_and_handles_non_array_data(): void {
		$modules = wp_script_modules();
		$modules->deregister( Entity_Actions::SCRIPT_MODULE_ID );

		$reflection = new \ReflectionClass( Plugin::class );
		/** @var Plugin $fresh */
		$fresh = $reflection->newInstanceWithoutConstructor();

		set_current_screen( 'front' );
		$fresh->register_entity_action_script_module();
		self::assertNull( $fresh->get_service( 'entity_actions' ) );
		self::assertNull( $modules->get_registered( Entity_Actions::SCRIPT_MODULE_ID ) );

		$entity_actions = new Entity_Actions();
		$entity_actions->register_script_module();
		self::assertNull( $modules->get_registered( Entity_Actions::SCRIPT_MODULE_ID ) );

		set_current_screen( 'edit-post' );
		try {
			$fresh->register_entity_action_script_module();
			self::assertInstanceOf( Entity_Actions::class, $fresh->get_service( 'entity_actions' ) );
			self::assertNotNull( $modules->get_registered( Entity_Actions::SCRIPT_MODULE_ID ) );
		} finally {
			$modules->deregister( Entity_Actions::SCRIPT_MODULE_ID );
			set_current_screen( 'front' );
		}

		$filtered = $entity_actions->filter_script_module_data( null );
		self::assertArrayHasKey( 'editorUrl', $filtered );
		self::assertStringContainsString( 'tools.php?page=pwbulk-editor', $filtered['editorUrl'] );
	}

	public function test_list_fields_ability_and_entity_actions_exclude_fse_post_types(): void {
		wp_set_current_user( $this->editor_id );

		$ability = wp_get_ability( 'presswow-bulkedit/list-fields' );
		self::assertNotNull( $ability );

		$wp_block_result      = $ability->execute( array( 'post_type' => 'wp_block' ) );
		$wp_navigation_result = $ability->execute( array( 'post_type' => 'wp_navigation' ) );

		self::assertInstanceOf( WP_Error::class, $wp_block_result );
		self::assertSame( 'invalid_post_type', $wp_block_result->get_error_code() );
		self::assertInstanceOf( WP_Error::class, $wp_navigation_result );
		self::assertSame( 'invalid_post_type', $wp_navigation_result->get_error_code() );

		$wp_block_actions = wp_get_registered_entity_actions( 'postType', 'wp_block' );
		self::assertNotContains( Entity_Actions::ACTION_ID, array_column( $wp_block_actions, 'id' ) );
	}
}
