<?php
/**
 * Main plugin orchestrator.
 *
 * @package PressWOW\BulkEdit
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit;

use PressWOW\BulkEdit\Abilities\Abilities_Registrar;
use PressWOW\BulkEdit\Admin\Editor_Page;
use PressWOW\BulkEdit\Admin\Editor_Query;
use PressWOW\BulkEdit\Admin\Editor_Table_Renderer;
use PressWOW\BulkEdit\Admin\Entity_Actions;
use PressWOW\BulkEdit\Admin\Post_List_Integration;
use PressWOW\BulkEdit\REST\Update_Controller;
use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Language_Source;
use PressWOW\BulkEdit\Services\MultiLanguage_Language_Source;
use PressWOW\BulkEdit\Services\Neutral_Language_Source;
use PressWOW\BulkEdit\Services\Post_Updater;
use WP_REST_Request;
use WP_REST_Response;

final class Plugin {

	private static ?Plugin $instance       = null;
	private bool $initialized              = false;
	private ?Field_Registry $registry      = null;
	private ?Post_Updater $updater         = null;
	private ?Editor_Page $editor_page      = null;
	private ?Entity_Actions $entity_action = null;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {}

	private function __clone() {}

	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ), 5 );
		add_action( 'wp_abilities_api_categories_init', array( Abilities_Registrar::class, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		add_action( 'init', array( $this, 'register_entity_action_module' ) );
		add_filter( 'script_module_data_' . Entity_Actions::SCRIPT_MODULE_ID, fn( mixed $data ): array => $this->entity_actions()->filter_script_module_data( $data ) );
		add_action( 'wp_entity_actions_api_init', array( $this, 'register_entity_actions' ) );

		if ( is_admin() ) {
			$this->editor_page()->register_hooks();
			( new Post_List_Integration() )->register_hooks();
		}
	}

	public function register_rest_routes(): void {
		( new Update_Controller( $this->post_updater(), $this->field_registry() ) )->register_routes();
		Editor_Page::register_filters_route( fn( WP_REST_Request $request ): WP_REST_Response => $this->editor_page()->rest_get_filters( $request ) );
	}

	public function register_abilities(): void {
		( new Abilities_Registrar( $this->field_registry(), $this->post_updater() ) )->register_abilities();
	}

	public function register_entity_action_module(): void {
		if ( is_admin() ) {
			$this->entity_actions()->register_script_module();
		}
	}

	public function register_entity_actions(): void {
		$this->entity_actions()->register_entity_actions();
	}

	public static function create_language_source( ?bool $multilanguage_available = null ): Language_Source {
		return ( $multilanguage_available ?? MultiLanguage_Language_Source::is_available() ) ? new MultiLanguage_Language_Source() : new Neutral_Language_Source();
	}

	private function field_registry(): Field_Registry {
		return $this->registry ??= new Field_Registry();
	}

	private function post_updater(): Post_Updater {
		return $this->updater ??= new Post_Updater();
	}

	private function editor_page(): Editor_Page {
		return $this->editor_page ??= new Editor_Page( $this->field_registry(), new Editor_Query( self::create_language_source() ), new Editor_Table_Renderer() );
	}

	private function entity_actions(): Entity_Actions {
		return $this->entity_action ??= new Entity_Actions();
	}
}
