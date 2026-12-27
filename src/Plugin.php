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
use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Language_Source;
use PressWOW\BulkEdit\Services\MultiLanguage_Language_Source;
use PressWOW\BulkEdit\Services\Neutral_Language_Source;
use PressWOW\BulkEdit\Services\Polylang_Language_Source;
use PressWOW\BulkEdit\Services\Post_Updater;
use PressWOW\BulkEdit\REST\Update_Controller;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Plugin singleton class.
 */
final class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether init() has already registered plugin hooks.
	 */
	private bool $initialized = false;

	/**
	 * Services container.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor for singleton.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->register_deferred_audiences();

		if ( is_admin() ) {
			$this->init_admin_services();
			$this->register_admin_hooks();
		}
	}

	/**
	 * Select the active multilingual provider source.
	 *
	 * Nullable availability arguments are an internal test seam. Runtime calls
	 * detect documented public functions directly.
	 *
	 * @param bool|null $multilanguage_available Override PressWOW Multi-Language availability.
	 * @param bool|null $polylang_available      Override Polylang availability.
	 * @return Language_Source
	 */
	public static function create_language_source( ?bool $multilanguage_available = null, ?bool $polylang_available = null ): Language_Source {
		if ( $multilanguage_available ?? MultiLanguage_Language_Source::is_available() ) {
			return new MultiLanguage_Language_Source();
		}

		if ( $polylang_available ?? Polylang_Language_Source::is_available() ) {
			return new Polylang_Language_Source();
		}

		return new Neutral_Language_Source();
	}

	/**
	 * Initialize shared field and updater services with manual DI.
	 *
	 * @return void
	 */
	private function init_data_services(): void {
		$this->field_registry();
		$this->post_updater();
	}

	/** Get or create the Field_Registry service. */
	private function field_registry(): Field_Registry {
		$service = $this->services['field_registry'] ?? null;
		if ( ! $service instanceof Field_Registry ) {
			$service                          = new Field_Registry();
			$this->services['field_registry'] = $service;
		}

		return $service;
	}

	/** Get or create the Post_Updater service. */
	private function post_updater(): Post_Updater {
		$service = $this->services['post_updater'] ?? null;
		if ( ! $service instanceof Post_Updater ) {
			$service                        = new Post_Updater();
			$this->services['post_updater'] = $service;
		}

		return $service;
	}

	/** Get or create the active Language_Source service. */
	private function language_source(): Language_Source {
		$service = $this->services['language_source'] ?? null;
		if ( ! $service instanceof Language_Source ) {
			$service                           = self::create_language_source();
			$this->services['language_source'] = $service;
		}

		return $service;
	}

	/** Compose the bulk editor page and its query/rendering collaborators. */
	private function init_editor_page_service(): Editor_Page {
		$this->init_data_services();

		$language_source = $this->language_source();

		$editor_query = $this->services['editor_query'] ?? null;
		if ( ! $editor_query instanceof Editor_Query ) {
			$editor_query                   = new Editor_Query( $language_source );
			$this->services['editor_query'] = $editor_query;
		}

		$table_renderer = $this->services['editor_table_renderer'] ?? null;
		if ( ! $table_renderer instanceof Editor_Table_Renderer ) {
			$table_renderer                          = new Editor_Table_Renderer();
			$this->services['editor_table_renderer'] = $table_renderer;
		}

		$editor_page = $this->services['editor_page'] ?? null;
		if ( ! $editor_page instanceof Editor_Page ) {
			$editor_page                   = new Editor_Page(
				$this->field_registry(),
				$editor_query,
				$table_renderer
			);
			$this->services['editor_page'] = $editor_page;
		}

		return $editor_page;
	}

	/** Compose administrator-only services. */
	private function init_admin_services(): void {
		$this->init_editor_page_service();

		if ( ! ( $this->services['post_list_integration'] ?? null ) instanceof Post_List_Integration ) {
			$this->services['post_list_integration'] = new Post_List_Integration();
		}
	}

	/** Compose REST-only services without eagerly constructing editor services. */
	private function init_rest_services(): Update_Controller {
		$this->init_data_services();

		$controller = $this->services['update_controller'] ?? null;
		if ( ! $controller instanceof Update_Controller ) {
			$controller                          = new Update_Controller(
				$this->post_updater(),
				$this->field_registry()
			);
			$this->services['update_controller'] = $controller;
		}

		return $controller;
	}

	/** Compose lazy Abilities API registrar. */
	private function init_abilities_service(): Abilities_Registrar {
		$this->init_data_services();

		$registrar = $this->services['abilities_registrar'] ?? null;
		if ( ! $registrar instanceof Abilities_Registrar ) {
			$registrar                             = new Abilities_Registrar(
				$this->field_registry(),
				$this->post_updater()
			);
			$this->services['abilities_registrar'] = $registrar;
		}

		return $registrar;
	}

	/** Compose lazy Entity Actions registrar. */
	private function init_entity_actions_service(): Entity_Actions {
		$entity_actions = $this->services['entity_actions'] ?? null;
		if ( ! $entity_actions instanceof Entity_Actions ) {
			$entity_actions                   = new Entity_Actions();
			$this->services['entity_actions'] = $entity_actions;
		}

		return $entity_actions;
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	private function register_admin_hooks(): void {
		$editor_page = $this->init_editor_page_service();
		$editor_page->register_hooks();

		$post_list_integration = $this->services['post_list_integration'] ?? null;
		if ( $post_list_integration instanceof Post_List_Integration ) {
			$post_list_integration->register_hooks();
		}
	}

	/** Register lazy REST, Abilities, and Entity Actions composition. */
	private function register_deferred_audiences(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_ability_categories' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		add_action( 'init', array( $this, 'register_entity_action_script_module' ) );
		add_filter( 'script_module_data_' . Entity_Actions::SCRIPT_MODULE_ID, array( $this, 'filter_entity_action_script_module_data' ) );
		add_action( 'wp_entity_actions_api_init', array( $this, 'register_entity_actions' ) );
	}

	/** Compose REST services before their route callbacks run. */
	public function register_rest_hooks(): void {
		$this->init_rest_services()->register_hooks();
		Editor_Page::register_filters_route( array( $this, 'handle_filters_rest_request' ) );
	}

	/**
	 * Handle `GET /pwbulk/v1/filters` with lazy editor composition.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response
	 */
	public function handle_filters_rest_request( WP_REST_Request $request ): WP_REST_Response {
		return $this->init_editor_page_service()->rest_get_filters( $request );
	}

	/** Register PressWOW Bulk Edit ability categories without instantiating services. */
	public function register_ability_categories(): void {
		Abilities_Registrar::register_categories();
	}

	/** Register PressWOW Bulk Edit abilities lazily. */
	public function register_abilities(): void {
		$this->init_abilities_service()->register_abilities();
	}

	/** Register the Entity Actions ES script module on admin requests only. */
	public function register_entity_action_script_module(): void {
		if ( ! is_admin() ) {
			return;
		}

		$this->init_entity_actions_service()->register_script_module();
	}

	/**
	 * Provide admin URL script module data for Entity Actions.
	 *
	 * @param mixed $data Existing script module data.
	 * @return array<string, mixed>
	 */
	public function filter_entity_action_script_module_data( mixed $data ): array {
		return $this->init_entity_actions_service()->filter_script_module_data( $data );
	}

	/** Register PressWOW Bulk Edit Entity Actions lazily. */
	public function register_entity_actions(): void {
		$this->init_entity_actions_service()->register_entity_actions();
	}

	/**
	 * Get a service from the container.
	 *
	 * @param string $name Service name.
	 * @return object|null
	 */
	public function get_service( string $name ): ?object {
		return $this->services[ $name ] ?? null;
	}
}
