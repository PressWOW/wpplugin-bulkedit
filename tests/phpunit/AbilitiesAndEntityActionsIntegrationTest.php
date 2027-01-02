<?php
/**
 * Integration tests for WordPress 7.2 Abilities API and Entity Actions.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Admin\Entity_Actions;
use PressWOW\BulkEdit\Plugin;
use ReflectionProperty;
use WP_Entity_Actions_Registry;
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
		set_current_screen( 'front' );

		parent::tear_down();
	}

	public function test_bulkedit_abilities_are_registered_and_public_in_rest(): void {
		self::assertTrue( wp_has_ability_category( 'presswow-bulkedit' ) );

		$list   = wp_get_ability( 'presswow-bulkedit/list-fields' );
		$update = wp_get_ability( 'presswow-bulkedit/update-field' );
		self::assertNotNull( $list );
		self::assertNotNull( $update );

		foreach ( array( $list, $update ) as $ability ) {
			$meta = $ability->get_meta();
			self::assertTrue( $meta['public'] ?? false );
			self::assertTrue( $meta['show_in_rest'] ?? false );
		}

		self::assertTrue( $list->get_meta()['annotations']['readonly'] ?? false );
		self::assertFalse( $update->get_meta()['annotations']['readonly'] ?? true );
		self::assertTrue( $update->get_meta()['annotations']['idempotent'] ?? false );
	}

	public function test_list_fields_ability_enforces_edit_posts_and_strips_callable_validators(): void {
		$ability = wp_get_ability( 'presswow-bulkedit/list-fields' );
		self::assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		self::assertInstanceOf( WP_Error::class, $ability->execute( array( 'post_type' => 'post' ) ) );

		$filter = static function ( array $fields ): array {
			$fields[] = array(
				'name'           => 'Custom Meta',
				'key'            => '_pwbulk_custom',
				'type'           => 'text',
				'field_type'     => 'meta',
				'default'        => false,
				'validate'       => static fn(): bool => true,
				'ai'             => true,
				'ai_prompt'      => 'Write a tagline.',
				'ai_prompt_file' => '/plugins/my-plugin/prompts/tagline.md',
				'ai_skills'      => array( 'brand-guidelines' ),
			);

			return $fields;
		};
		add_filter( 'pwbulk_register_fields', $filter );

		try {
			wp_set_current_user( $this->editor_id );
			$result = $ability->execute( array() );
		} finally {
			remove_filter( 'pwbulk_register_fields', $filter );
		}

		self::assertIsArray( $result );
		self::assertSame( 'post', $result['post_type'] );
		self::assertNotEmpty( $result['fields'] );

		$custom_field = null;
		foreach ( $result['fields'] as $field ) {
			self::assertArrayNotHasKey( 'validate', $field );
			if ( '_pwbulk_custom' === ( $field['key'] ?? '' ) ) {
				$custom_field = $field;
			}
		}

		self::assertIsArray( $custom_field );
		self::assertTrue( $custom_field['ai'] ?? false );
		self::assertSame( 'Write a tagline.', $custom_field['ai_prompt'] ?? null );
		self::assertSame( '/plugins/my-plugin/prompts/tagline.md', $custom_field['ai_prompt_file'] ?? null );
		self::assertSame( array( 'brand-guidelines' ), $custom_field['ai_skills'] ?? null );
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

		$payload = array(
			'post_id'    => $post_id,
			'field_key'  => 'post_title',
			'field_type' => 'post_field',
			'value'      => 'Blocked Title',
		);

		wp_set_current_user( $this->subscriber_id );
		self::assertInstanceOf( WP_Error::class, $ability->execute( $payload ) );

		wp_set_current_user( $this->author_id );
		self::assertInstanceOf( WP_Error::class, $ability->execute( $payload ) );

		wp_set_current_user( $this->editor_id );
		$payload['value'] = 'Updated Via Ability';
		$result           = $ability->execute( $payload );

		self::assertIsArray( $result );
		self::assertSame( $post_id, $result['post_id'] );
		self::assertSame( 'post_title', $result['field_key'] );
		self::assertSame( 'post_field', $result['field_type'] );
		self::assertTrue( $result['updated'] );
		self::assertSame( 'Updated Via Ability', get_the_title( $post_id ) );

		$block_id   = self::factory()->post->create( array( 'post_type' => 'wp_block', 'post_status' => 'publish' ) );
		$block_err  = $ability->execute( array( 'post_id' => $block_id, 'field_key' => 'post_title', 'field_type' => 'post_field', 'value' => 'Blocked' ) );
		self::assertInstanceOf( WP_Error::class, $block_err );
		self::assertSame( 'invalid_post_type', $block_err->get_error_code() );
	}

	public function test_entity_action_is_registered_for_editable_users_and_blocked_for_subscribers(): void {
		// Initialize the real singleton registry as an editor first so subsequent tests are not poisoned.
		wp_set_current_user( $this->editor_id );
		$actions = wp_get_registered_entity_actions( 'postType', 'post' );
		self::assertContains( Entity_Actions::ACTION_ID, array_column( $actions, 'id' ) );
		self::assertContains( Entity_Actions::SCRIPT_MODULE_ID, array_column( wp_get_registered_entity_action_modules( 'postType', 'post' ), 'id' ) );

		$data = apply_filters( 'script_module_data_' . Entity_Actions::SCRIPT_MODULE_ID, array() );
		self::assertStringContainsString( 'tools.php?page=pwbulk-editor', $data['editorUrl'] ?? '' );

		// Exercise the subscriber capability gate on a fresh registry instance, then restore the editor singleton.
		$instance_prop  = new ReflectionProperty( WP_Entity_Actions_Registry::class, 'instance' );
		$saved_instance = $instance_prop->getValue();
		try {
			$instance_prop->setValue( null, null );
			wp_set_current_user( $this->subscriber_id );
			self::assertNotContains(
				Entity_Actions::ACTION_ID,
				array_column( wp_get_registered_entity_actions( 'postType', 'post' ), 'id' )
			);
			self::assertNotContains(
				Entity_Actions::SCRIPT_MODULE_ID,
				array_column( wp_get_registered_entity_action_modules( 'postType', 'post' ), 'id' )
			);
		} finally {
			$instance_prop->setValue( null, $saved_instance );
		}
	}

	public function test_entity_action_script_module_is_gated_to_admin_and_handles_non_array_data(): void {
		$modules        = wp_script_modules();
		$entity_actions = new Entity_Actions();
		$was_registered = null !== $modules->get_registered( Entity_Actions::SCRIPT_MODULE_ID );
		$modules->deregister( Entity_Actions::SCRIPT_MODULE_ID );

		try {
			set_current_screen( 'front' );
			$entity_actions->register_script_module();
			self::assertNull( $modules->get_registered( Entity_Actions::SCRIPT_MODULE_ID ) );

			set_current_screen( 'edit-post' );
			$entity_actions->register_script_module();
			self::assertNotNull( $modules->get_registered( Entity_Actions::SCRIPT_MODULE_ID ) );
		} finally {
			if ( ! $was_registered ) {
				$modules->deregister( Entity_Actions::SCRIPT_MODULE_ID );
			}
		}

		$filtered = $entity_actions->filter_script_module_data( null );
		self::assertStringContainsString( 'tools.php?page=pwbulk-editor', $filtered['editorUrl'] ?? '' );
	}

	public function test_list_fields_ability_and_entity_actions_exclude_fse_post_types(): void {
		wp_set_current_user( $this->editor_id );

		$ability = wp_get_ability( 'presswow-bulkedit/list-fields' );
		self::assertNotNull( $ability );

		foreach ( array( 'wp_block', 'wp_navigation' ) as $excluded_type ) {
			$result = $ability->execute( array( 'post_type' => $excluded_type ) );
			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( 'invalid_post_type', $result->get_error_code() );
		}

		self::assertContains(
			Entity_Actions::ACTION_ID,
			array_column( wp_get_registered_entity_actions( 'postType', 'post' ), 'id' )
		);

		foreach ( array( 'wp_block', 'wp_navigation' ) as $excluded_type ) {
			$excluded_actions = wp_get_registered_entity_actions( 'postType', $excluded_type );
			self::assertNotContains( Entity_Actions::ACTION_ID, array_column( $excluded_actions, 'id' ) );
		}
	}
}
