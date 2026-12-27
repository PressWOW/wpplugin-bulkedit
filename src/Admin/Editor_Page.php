<?php
/**
 * Main bulk editor admin page.
 *
 * Orchestrates the bulk edit admin screen, asset loading, REST filter refresh,
 * filter form controls, and field toggle panel.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Taxonomy;

/**
 * The bulk editor admin page.
 *
 * @phpstan-import-type FieldDefinition from Field_Registry
 */
final class Editor_Page {

	/**
	 * Query service for editor posts and filter options.
	 *
	 * @var Editor_Query
	 */
	private Editor_Query $editor_query;

	/**
	 * Table and pagination renderer.
	 *
	 * @var Editor_Table_Renderer
	 */
	private Editor_Table_Renderer $table_renderer;

	/**
	 * Constructor.
	 *
	 * @param Field_Registry             $field_registry The field registry service.
	 * @param Editor_Query|null          $editor_query   Optional post and filter query service.
	 * @param Editor_Table_Renderer|null $table_renderer Optional data table renderer.
	 */
	public function __construct(
		private Field_Registry $field_registry,
		?Editor_Query $editor_query = null,
		?Editor_Table_Renderer $table_renderer = null
	) {
		$this->editor_query   = $editor_query ?? new Editor_Query();
		$this->table_renderer = $table_renderer ?? new Editor_Table_Renderer();
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the REST route that refreshes the filter row.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		self::register_filters_route( array( $this, 'rest_get_filters' ) );
	}

	/**
	 * Register the `/pwbulk/v1/filters` route with the supplied callback.
	 *
	 * @param callable $callback Route handler receiving WP_REST_Request.
	 * @return void
	 */
	public static function register_filters_route( callable $callback ): void {
		register_rest_route(
			'pwbulk/v1',
			'/filters',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => $callback,
				'permission_callback' => array( self::class, 'check_filters_permission' ),
				'args'                => array(
					'pwbulk_type'  => array(
						'required'          => false,
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'post_status'  => array(
						'required'          => false,
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'pwbulk_lang'  => array(
						'required'          => false,
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'fields'       => array(
						'required' => false,
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
					),
					'known_fields' => array(
						'required' => false,
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
					),
				),
			)
		);
	}

	/**
	 * Permission check for the filter-row refresh endpoint.
	 *
	 * Mirrors the capability that gates the editor page itself.
	 *
	 * @return bool
	 */
	public static function check_filters_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Return the refreshed filter row markup for the requested post type.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response
	 */
	public function rest_get_filters( WP_REST_Request $request ): WP_REST_Response {
		$raw_post_type = $request->get_param( 'pwbulk_type' );
		$raw_status    = $request->get_param( 'post_status' );
		$raw_language  = $request->get_param( 'pwbulk_lang' );

		$post_type = is_string( $raw_post_type ) ? $raw_post_type : '';
		$status    = is_string( $raw_status ) ? $raw_status : '';
		$language  = is_string( $raw_language ) ? $raw_language : '';

		$active_fields = $this->sanitize_string_array_param( $request->get_param( 'fields' ) );
		$known_fields  = $this->sanitize_string_array_param( $request->get_param( 'known_fields' ) );

		return new WP_REST_Response(
			array(
				'html' => $this->get_refreshed_filter_form_html( $post_type, $status, $language, $active_fields, $known_fields ),
			)
		);
	}

	/**
	 * Add the editor page under the Tools menu.
	 *
	 * @return void
	 */
	public function add_menu_page(): void {
		add_management_page(
			__( 'Bulk Editor', 'presswow-bulkedit' ),
			__( 'Bulk Editor', 'presswow-bulkedit' ),
			'edit_posts',
			'pwbulk-editor',
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueue CSS and JS assets on our page only.
	 *
	 * @param mixed $hook The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( mixed $hook ): void {
		if ( 'tools_page_pwbulk-editor' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'pwbulk-editor',
			PWBULK_URL . 'assets/css/bulk-editor.css',
			array( 'wp-theme' ),
			PWBULK_VERSION
		);

		wp_enqueue_script(
			'pwbulk-editor',
			PWBULK_URL . 'assets/js/bulk-editor.js',
			array( 'jquery' ),
			PWBULK_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'pwbulk-editor',
			'pwbulkSettings',
			array(
				'restUrl' => rest_url( 'pwbulk/v1/' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'saving'           => __( 'Saving...', 'presswow-bulkedit' ),
					'saved'            => __( 'Saved', 'presswow-bulkedit' ),
					'error'            => __( 'Error saving', 'presswow-bulkedit' ),
					'noResults'        => __( 'No posts found matching your filters.', 'presswow-bulkedit' ),
					'quickViewLoading' => __( 'Loading...', 'presswow-bulkedit' ),
					'quickViewError'   => __( 'Could not load preview.', 'presswow-bulkedit' ),
					'quickViewClose'   => __( 'Close preview', 'presswow-bulkedit' ),
				),
			)
		);
	}

	/**
	 * Render the bulk editor page.
	 *
	 * @return void
	 */
	public function render(): void {
		// Parse query parameters.
		$post_type    = $this->get_query_param( 'pwbulk_type' );
		$raw_post_ids = $this->get_query_param( 'post_ids' );
		$post_ids     = array();

		if ( '' !== $raw_post_ids ) {
			$post_ids = array_map( 'absint', explode( ',', $raw_post_ids ) );
			$post_ids = array_values( array_filter( $post_ids ) );
		}

		$requested_fields = $this->get_query_string_array_param( 'fields' );
		$known_fields     = $this->get_query_string_array_param( 'known_fields' );

		$month    = $this->get_query_param( 'm' );
		$status   = $this->get_query_param( 'post_status', 'key' );
		$taxonomy = $this->get_query_param( 'taxonomy' );
		$term     = $this->get_query_param( 'term' );
		$language = $this->get_query_param( 'pwbulk_lang' );
		$parent   = $this->get_query_param( 'pwbulk_parent' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
		$paged = ( isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ) ? max( 1, absint( wp_unslash( (string) $_GET['paged'] ) ) ) : 1;

		$post_type = $this->normalize_post_type( $post_type );

		if ( ! in_array( $status, Editor_Query::FILTERABLE_POST_STATUSES, true ) ) {
			$status = '';
		}

		// Determine context and which filters to show.
		$from_bulk    = ! empty( $post_ids );
		$show_filters = ! $from_bulk;

		// Validate the language filter against the configured languages.
		// An empty value means "follow the current admin language"; the special
		// "all" value forces every language to be shown.
		if ( 'all' !== $language && '' !== $language && ! array_key_exists( $language, $this->editor_query->get_languages() ) ) {
			$language = '';
		}

		// Validate the parent filter: "" = all, "top" = top-level only, or a post ID.
		if ( 'top' !== $parent && '' !== $parent && ! ctype_digit( $parent ) ) {
			$parent = '';
		}

		$filter_params = array_filter(
			array(
				'm'             => $month,
				'post_status'   => $status,
				'taxonomy'      => $taxonomy,
				'term'          => $term,
				'pwbulk_lang'   => $language,
				'pwbulk_parent' => $parent,
			),
			static fn( string $value ): bool => '' !== $value
		);

		$pagination_params = array_merge(
			array(
				'page'        => 'pwbulk-editor',
				'pwbulk_type' => $post_type,
			),
			$filter_params
		);

		if ( ! empty( $post_ids ) ) {
			$pagination_params['post_ids'] = implode( ',', array_map( 'strval', $post_ids ) );
		}

		if ( ! empty( $requested_fields ) ) {
			$pagination_params['fields'] = $requested_fields;
		}

		if ( ! empty( $known_fields ) ) {
			$pagination_params['known_fields'] = $known_fields;
		}

		// Active fields from URL or defaults.
		$fields        = $this->field_registry->get_fields( $post_type );
		$active_fields = $this->get_active_fields( $fields, $requested_fields, $known_fields );

		// Query posts.
		$per_page     = 100;
		$query_result = $this->editor_query->query_posts( $post_type, $post_ids, $month, $status, $taxonomy, $term, $language, $parent, $paged, $per_page );

		// Render.
		$this->render_page_header();

		if ( $show_filters ) {
			echo '<div class="pwbulk-filters">';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside get_filter_form_html().
			echo $this->get_filter_form_html( $post_type, $month, $status, $taxonomy, $term, $language, $parent, array_column( $active_fields, 'key' ), array_column( $fields, 'key' ) );
			echo '</div>';
		}

		$this->render_field_toggle( $fields, $active_fields, $post_type, $post_ids, $filter_params );
		$this->table_renderer->render( $query_result, $active_fields, $paged, $per_page, $pagination_params );

		echo '</div>'; // Close .wrap opened in render_page_header().
	}

	/**
	 * Render the filter row HTML for a post type, applying the carry-over rules.
	 *
	 * Used by the REST endpoint that refreshes the filter row when the post type
	 * dropdown changes. Universal filters (status, language) carry over and so
	 * does the column selection: the active and known field keys from the previous
	 * type are echoed back as hidden inputs so a later **Apply Filters** keeps the
	 * chosen columns (columns new to the type fall back to their default). Only the
	 * type-specific filters (month, taxonomy, term, parent) reset.
	 *
	 * @param string             $post_type         Requested post type slug.
	 * @param string             $status            Carried-over status filter.
	 * @param string             $language          Carried-over language filter.
	 * @param array<int, string> $active_field_keys Keys of the columns active before the switch.
	 * @param array<int, string> $known_field_keys  Keys of every column available before the switch.
	 * @return string
	 */
	public function get_refreshed_filter_form_html( string $post_type, string $status, string $language, array $active_field_keys = array(), array $known_field_keys = array() ): string {
		$post_type = $this->normalize_post_type( $post_type );

		if ( ! in_array( $status, Editor_Query::FILTERABLE_POST_STATUSES, true ) ) {
			$status = '';
		}

		if ( 'all' !== $language && '' !== $language && ! array_key_exists( $language, $this->editor_query->get_languages() ) ) {
			$language = '';
		}

		return $this->get_filter_form_html( $post_type, '', $status, '', '', $language, '', $active_field_keys, $known_field_keys );
	}

	/**
	 * Render the page header.
	 *
	 * @return void
	 */
	private function render_page_header(): void {
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Bulk Editor', 'presswow-bulkedit' ); ?></h1>
			<hr class="wp-header-end">
		<?php
	}

	/**
	 * Build the filter form markup as a string.
	 *
	 * Returned as a string so the same markup can be echoed on initial page load
	 * and returned from the REST endpoint that refreshes the filter row when the
	 * post type changes (without re-querying the results table).
	 *
	 * @param string             $post_type         Current post type.
	 * @param string             $month             Current month filter.
	 * @param string             $status            Current post status filter.
	 * @param string             $taxonomy          Current taxonomy filter.
	 * @param string             $term              Current term filter.
	 * @param string             $language          Current language filter.
	 * @param string             $parent_filter     Current parent filter.
	 * @param array<int, string> $active_field_keys Keys of the currently active columns.
	 * @param array<int, string> $known_field_keys  Keys of every column available when the selection was made.
	 * @return string
	 */
	private function get_filter_form_html( string $post_type, string $month, string $status, string $taxonomy, string $term, string $language, string $parent_filter, array $active_field_keys = array(), array $known_field_keys = array() ): string {
		$post_types = Field_Registry::get_supported_post_type_objects();
		$taxonomies = get_object_taxonomies( $post_type, 'objects' );
		ob_start();
		?>
			<form method="get" action="<?php echo esc_url( admin_url( 'tools.php' ) ); ?>" class="pwbulk-filters__form">
				<input type="hidden" name="page" value="pwbulk-editor">

		<?php
		// Preserve the active field selection so applying filters does not reset
		// the chosen columns back to the defaults.
		foreach ( $active_field_keys as $field_key ) :
			?>
				<input type="hidden" name="fields[]" value="<?php echo esc_attr( $field_key ); ?>">
			<?php
		endforeach;

		// Report every column that existed when the selection was made. On a
		// post-type switch this lets get_active_fields() keep deselected columns
		// off while letting columns that are new to the type use their default.
		foreach ( $known_field_keys as $field_key ) :
			?>
				<input type="hidden" name="known_fields[]" value="<?php echo esc_attr( $field_key ); ?>">
			<?php
		endforeach;
		?>

		<?php
		// phpcs:disable Generic.WhiteSpace.ScopeIndent -- Preserve the existing rendered whitespace around this now-unconditional template block.
		?>
					<label for="pwbulk-post-type" class="screen-reader-text">
			<?php esc_html_e( 'Post Type', 'presswow-bulkedit' ); ?>
					</label>
					<select name="pwbulk_type" id="pwbulk-post-type" class="pwbulk-filters__select">
			<?php foreach ( $post_types as $pt ) : ?>
							<option value="<?php echo esc_attr( $pt->name ); ?>" <?php selected( $post_type, $pt->name ); ?>>
				<?php echo esc_html( $pt->labels->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php
		// phpcs:enable Generic.WhiteSpace.ScopeIndent
		?>

		<?php $this->render_status_dropdown( $status ); ?>

		<?php $this->render_month_dropdown( $post_type, $month ); ?>

		<?php $this->render_language_dropdown( $language ); ?>

		<?php $this->render_parent_dropdown( $post_type, $parent_filter ); ?>

		<?php foreach ( $taxonomies as $tax ) : ?>
			<?php
			if ( ! $tax instanceof WP_Taxonomy || ! $tax->show_ui ) {
				continue;
			}
			?>
			<?php $this->render_taxonomy_filter( $tax, $taxonomy, $term ); ?>
				<?php endforeach; ?>

				<input type="submit" name="filter_action" id="filter_action" class="button button-secondary" value="<?php esc_attr_e( 'Apply Filters', 'presswow-bulkedit' ); ?>">
			</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Normalize a requested post type to a valid, UI-visible slug.
	 *
	 * Falls back to "post" when the slug is empty or not a registered type with
	 * a UI, mirroring the validation in render().
	 *
	 * @param string $post_type Raw post type slug.
	 * @return string
	 */
	private function normalize_post_type( string $post_type ): string {
		if ( '' === $post_type || ! Field_Registry::is_supported_post_type( $post_type ) ) {
			return 'post';
		}

		return $post_type;
	}

	/**
	 * Render the post status dropdown filter.
	 *
	 * @param string $status Current post status filter.
	 * @return void
	 */
	private function render_status_dropdown( string $status ): void {
		$options = array(
			'publish' => __( 'Published', 'presswow-bulkedit' ),
			'draft'   => __( 'Draft', 'presswow-bulkedit' ),
			'pending' => __( 'Pending', 'presswow-bulkedit' ),
			'future'  => __( 'Scheduled', 'presswow-bulkedit' ),
			'private' => __( 'Private', 'presswow-bulkedit' ),
			'trash'   => __( 'Trash', 'presswow-bulkedit' ),
		);
		?>
		<label for="pwbulk-post-status" class="screen-reader-text">
		<?php esc_html_e( 'Filter by status', 'presswow-bulkedit' ); ?>
		</label>
		<select name="post_status" id="pwbulk-post-status" class="pwbulk-filters__select">
			<option value=""><?php esc_html_e( 'All statuses', 'presswow-bulkedit' ); ?></option>
		<?php foreach ( $options as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>>
			<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render the month dropdown filter.
	 *
	 * @param string $post_type Current post type.
	 * @param string $month     Current month value.
	 * @return void
	 */
	private function render_month_dropdown( string $post_type, string $month ): void {
		$months = $this->editor_query->get_available_months( $post_type );
		?>
		<label for="pwbulk-month" class="screen-reader-text">
		<?php esc_html_e( 'Filter by date', 'presswow-bulkedit' ); ?>
		</label>
		<select name="m" id="pwbulk-month" class="pwbulk-filters__select">
			<option value=""><?php esc_html_e( 'All dates', 'presswow-bulkedit' ); ?></option>
		<?php foreach ( $months as $m ) : ?>
			<?php
			$value = sprintf( '%04d%02d', $m['year'], $m['month'] );
			$label = sprintf(
					/* translators: 1: Month name, 2: Year */
				__( '%1$s %2$d', 'presswow-bulkedit' ),
				$GLOBALS['wp_locale']->get_month( str_pad( (string) $m['month'], 2, '0', STR_PAD_LEFT ) ),
				$m['year']
			);
			?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $month, $value ); ?>>
			<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render the provider-neutral language dropdown filter.
	 *
	 * Only rendered when a multilingual plugin reports configured languages.
	 * An empty selection follows the current admin language; the "all" value
	 * forces every language to appear.
	 *
	 * @param string $language Current language filter value.
	 * @return void
	 */
	private function render_language_dropdown( string $language ): void {
		$languages = $this->editor_query->get_languages();

		if ( empty( $languages ) ) {
			return;
		}
		?>
		<label for="pwbulk-language" class="screen-reader-text">
		<?php esc_html_e( 'Filter by language', 'presswow-bulkedit' ); ?>
		</label>
		<select name="pwbulk_lang" id="pwbulk-language" class="pwbulk-filters__select">
			<option value="" <?php selected( '', $language ); ?>><?php esc_html_e( 'Current language', 'presswow-bulkedit' ); ?></option>
			<option value="all" <?php selected( 'all', $language ); ?>><?php esc_html_e( 'All languages', 'presswow-bulkedit' ); ?></option>
		<?php foreach ( $languages as $slug => $name ) : ?>
				<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, $language ); ?>>
			<?php echo esc_html( $name ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render the parent dropdown filter for hierarchical post types.
	 *
	 * Shows "All parents" (no filter), "Top level only" (no parent), and every
	 * post that is currently a parent of at least one other post, ordered by
	 * menu order then title.
	 *
	 * @param string $post_type     Current post type.
	 * @param string $parent_filter Current parent filter value.
	 * @return void
	 */
	private function render_parent_dropdown( string $post_type, string $parent_filter ): void {
		if ( ! is_post_type_hierarchical( $post_type ) ) {
			return;
		}

		$options = $this->editor_query->get_parent_options( $post_type );
		?>
		<label for="pwbulk-parent" class="screen-reader-text">
		<?php esc_html_e( 'Filter by parent', 'presswow-bulkedit' ); ?>
		</label>
		<select name="pwbulk_parent" id="pwbulk-parent" class="pwbulk-filters__select">
			<option value="" <?php selected( '', $parent_filter ); ?>><?php esc_html_e( 'All parents', 'presswow-bulkedit' ); ?></option>
			<option value="top" <?php selected( 'top', $parent_filter ); ?>><?php esc_html_e( 'Top level only', 'presswow-bulkedit' ); ?></option>
		<?php foreach ( $options as $id => $title ) : ?>
				<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( (string) $id, $parent_filter ); ?>>
			<?php echo esc_html( $title ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render a taxonomy filter dropdown.
	 *
	 * @param WP_Taxonomy $taxonomy_obj The taxonomy object.
	 * @param string      $taxonomy     Current taxonomy filter.
	 * @param string      $term         Current term filter.
	 * @return void
	 */
	private function render_taxonomy_filter( WP_Taxonomy $taxonomy_obj, string $taxonomy, string $term ): void {
		$sorted_terms = $this->table_renderer->get_sorted_taxonomy_terms( $taxonomy_obj->name );

		if ( empty( $sorted_terms ) ) {
			return;
		}
		$is_selected = $taxonomy === $taxonomy_obj->name;

		// When this taxonomy is the active filter, add a hidden field for the taxonomy name.
		if ( $is_selected ) :
			?>
			<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy_obj->name ); ?>">
		<?php endif; ?>
		<label for="pwbulk-tax-<?php echo esc_attr( $taxonomy_obj->name ); ?>" class="screen-reader-text">
		<?php echo esc_html( $taxonomy_obj->labels->name ); ?>
		</label>
		<select
		<?php if ( $is_selected ) : ?>
				name="term"
			<?php endif; ?>
			id="pwbulk-tax-<?php echo esc_attr( $taxonomy_obj->name ); ?>"
			class="pwbulk-filters__select pwbulk-filters__taxonomy-select"
			data-taxonomy="<?php echo esc_attr( $taxonomy_obj->name ); ?>"
		>
			<option value="">
		<?php
		/* translators: %s: Taxonomy name */
		printf( esc_html__( 'All %s', 'presswow-bulkedit' ), esc_html( $taxonomy_obj->labels->name ) );
		?>
			</option>
		<?php foreach ( $sorted_terms as $entry ) : ?>
			<?php $indent = str_repeat( "\xC2\xA0\xC2\xA0", $entry['depth'] ); ?>
				<option value="<?php echo esc_attr( $entry['term']->slug ); ?>" <?php selected( $is_selected && $term === $entry['term']->slug ); ?>>
			<?php echo $indent; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- non-breaking spaces only. ?>
			<?php echo esc_html( $entry['term']->name ); ?>
					(<?php echo esc_html( (string) $entry['term']->count ); ?>)
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render the field toggle panel.
	 *
	 * @param array<int, FieldDefinition> $fields        All available fields.
	 * @param array<int, FieldDefinition> $active_fields Active field definitions.
	 * @param string                      $post_type     Current post type.
	 * @param array<int, int>             $post_ids      Selected post IDs (if from bulk action).
	 * @param array<string, string>       $filter_params Normalized non-empty filter query arguments.
	 * @return void
	 */
	private function render_field_toggle( array $fields, array $active_fields, string $post_type, array $post_ids, array $filter_params ): void {
		$active_keys = array_column( $active_fields, 'key' );
		?>
		<div class="pwbulk-field-toggle pwbulk-field-toggle--open">
			<button type="button" class="pwbulk-field-toggle__header" aria-expanded="true">
				<span class="pwbulk-field-toggle__title">
		<?php esc_html_e( 'Field Selection', 'presswow-bulkedit' ); ?>
				</span>
				<span class="pwbulk-field-toggle__arrow dashicons dashicons-arrow-down-alt2"></span>
			</button>
			<div class="pwbulk-field-toggle__body">
				<form method="get" action="<?php echo esc_url( admin_url( 'tools.php' ) ); ?>" class="pwbulk-field-toggle__form">
					<input type="hidden" name="page" value="pwbulk-editor">
					<input type="hidden" name="pwbulk_type" value="<?php echo esc_attr( $post_type ); ?>">
		<?php foreach ( $fields as $field ) : ?>
						<input type="hidden" name="known_fields[]" value="<?php echo esc_attr( $field['key'] ); ?>">
					<?php endforeach; ?>
		<?php if ( ! empty( $post_ids ) ) : ?>
						<input type="hidden" name="post_ids" value="<?php echo esc_attr( implode( ',', $post_ids ) ); ?>">
					<?php endif; ?>
		<?php
		// Preserve current normalized filter state as hidden fields.
		foreach ( $filter_params as $param => $value ) :
			?>
						<input type="hidden" name="<?php echo esc_attr( $param ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php
		endforeach;
		?>

					<div class="pwbulk-field-toggle__grid">
		<?php foreach ( $fields as $field ) : ?>
							<label class="pwbulk-field-toggle__item">
								<input
									type="checkbox"
									name="fields[]"
									value="<?php echo esc_attr( $field['key'] ); ?>"
			<?php checked( in_array( $field['key'], $active_keys, true ) ); ?>
								>
			<?php echo esc_html( $field['name'] ); ?>
							</label>
						<?php endforeach; ?>
					</div>

		<?php submit_button( __( 'Update Columns', 'presswow-bulkedit' ), 'secondary', 'update_fields', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Get a sanitized scalar query parameter.
	 *
	 * @param string $param Query parameter name.
	 * @param string $type  Sanitization type.
	 * @return string
	 */
	private function get_query_param( string $param, string $type = 'text' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Helper reads sanitized query filters for the admin view.
		if ( ! isset( $_GET[ $param ] ) || ! is_scalar( $_GET[ $param ] ) ) {
			return '';
		}

		if ( 'key' === $type ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Helper reads sanitized query filters for the admin view.
			return sanitize_key( wp_unslash( (string) $_GET[ $param ] ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Helper reads sanitized query filters for the admin view.
		return sanitize_text_field( wp_unslash( (string) $_GET[ $param ] ) );
	}

	/**
	 * Get a sanitized list of scalar query parameters.
	 *
	 * @param string $param Query parameter name.
	 * @return array<int, string>|null
	 */
	private function get_query_string_array_param( string $param ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Helper reads sanitized query filters for the admin view.
		if ( ! isset( $_GET[ $param ] ) || ! is_array( $_GET[ $param ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each element is scalar-checked, unslashed, and sanitized below.
		return $this->sanitize_string_array_param( wp_unslash( $_GET[ $param ] ) );
	}

	/**
	 * Sanitize an arbitrary array parameter to a list of strings.
	 *
	 * @param mixed $raw Raw parameter value.
	 * @return array<int, string>
	 */
	private function sanitize_string_array_param( mixed $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$result = array();

		foreach ( $raw as $item ) {
			if ( is_scalar( $item ) ) {
				$result[] = sanitize_text_field( (string) $item );
			}
		}

		return $result;
	}

	/**
	 * Get the active fields based on URL params or defaults.
	 *
	 * @param array<int, FieldDefinition> $fields           All available fields.
	 * @param array<int, string>|null     $requested_fields Sanitized fields[] query values.
	 * @param array<int, string>|null     $known_fields     Sanitized known_fields[] query values.
	 * @return array<int, FieldDefinition> Active field definitions.
	 */
	private function get_active_fields( array $fields, ?array $requested_fields, ?array $known_fields ): array {
		if ( null !== $requested_fields ) {
			// The form reports which columns it knew about when the selection was
			// made (known_fields[]). This lets the carry-over across a post-type
			// switch tell three cases apart per column:
			// - in $requested_fields     => the user kept it on.
			// - in $known but not chosen => the user turned it off; keep it off.
			// - not in $known            => the column is new to this post type;
			//                               fall back to its own default.
			// When known_fields[] is absent (legacy URLs, direct links) we keep the
			// previous behavior: the active set is the intersection of $requested_fields
			// and the available fields.
			$active = array();
			foreach ( $fields as $field ) {
				$key = $field['key'];

				if ( in_array( $key, $requested_fields, true ) ) {
					$active[] = $field;
				} elseif ( null !== $known_fields && ! in_array( $key, $known_fields, true ) && true === $field['default'] ) {
					$active[] = $field;
				}
			}

			if ( ! empty( $active ) ) {
				return $active;
			}
		}

		return array_values(
			array_filter(
				$fields,
				fn( array $field ): bool => true === $field['default']
			)
		);
	}
}
