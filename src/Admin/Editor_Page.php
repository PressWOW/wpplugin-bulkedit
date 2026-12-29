<?php
/**
 * Main bulk editor admin page.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Post_Updater;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Taxonomy;

/**
 * Orchestrates the bulk editor admin screen, assets, REST filter refresh, and filter/column controls.
 *
 * @phpstan-import-type FieldDefinition from Field_Registry
 */
final class Editor_Page {

	private Editor_Query $editor_query;
	private Editor_Table_Renderer $table_renderer;

	public function __construct(
		private readonly Field_Registry $field_registry,
		?Editor_Query $editor_query = null,
		?Editor_Table_Renderer $table_renderer = null
	) {
		$this->editor_query   = $editor_query ?? new Editor_Query();
		$this->table_renderer = $table_renderer ?? new Editor_Table_Renderer();
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/** @param callable $callback Route handler receiving WP_REST_Request. */
	public static function register_filters_route( callable $callback ): void {
		$str = array(
			'required'          => false,
			'type'              => 'string',
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => 'sanitize_text_field',
		);
		$arr = array(
			'required' => false,
			'type'     => 'array',
			'items'    => array( 'type' => 'string' ),
		);

		register_rest_route(
			'pwbulk/v1',
			'/filters',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => $callback,
				'permission_callback' => array( self::class, 'check_filters_permission' ),
				'args'                => array(
					'pwbulk_type'  => $str,
					'post_status'  => $str,
					'pwbulk_lang'  => $str,
					'fields'       => $arr,
					'known_fields' => $arr,
				),
			)
		);
	}

	public static function check_filters_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function rest_get_filters( WP_REST_Request $request ): WP_REST_Response {
		$str = static fn( string $key ): string => is_string( $request->get_param( $key ) ) ? $request->get_param( $key ) : '';
		return new WP_REST_Response(
			array(
				'html' => $this->get_refreshed_filter_form_html(
					$str( 'pwbulk_type' ),
					$str( 'post_status' ),
					$str( 'pwbulk_lang' ),
					Post_Updater::sanitize_string_array( $request->get_param( 'fields' ) ),
					Post_Updater::sanitize_string_array( $request->get_param( 'known_fields' ) )
				),
			)
		);
	}

	public function add_menu_page(): void {
		add_management_page( __( 'Bulk Editor', 'presswow-bulkedit' ), __( 'Bulk Editor', 'presswow-bulkedit' ), 'edit_posts', 'pwbulk-editor', array( $this, 'render' ) );
	}

	public function enqueue_assets( mixed $hook ): void {
		if ( 'tools_page_pwbulk-editor' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'pwbulk-editor', PWBULK_URL . 'assets/css/bulk-editor.css', array( 'wp-theme' ), PWBULK_VERSION );
		wp_enqueue_script(
			'pwbulk-editor',
			PWBULK_URL . 'assets/js/bulk-editor.js',
			array(),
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
					'quickViewLoading' => __( 'Loading...', 'presswow-bulkedit' ),
					'quickViewError'   => __( 'Could not load preview.', 'presswow-bulkedit' ),
					'quickViewClose'   => __( 'Close preview', 'presswow-bulkedit' ),
				),
			)
		);
	}

	public function render(): void {
		$raw_ids          = $this->get_query_param( 'post_ids' );
		$post_ids         = '' !== $raw_ids ? array_values( array_filter( array_map( 'absint', explode( ',', $raw_ids ) ) ) ) : array();
		$requested_fields = $this->get_query_array_param( 'fields' );
		$known_fields     = $this->get_query_array_param( 'known_fields' );
		$post_type        = $this->normalize_post_type( $this->get_query_param( 'pwbulk_type' ) );
		$month            = $this->get_query_param( 'm' );
		$status           = $this->normalize_status( $this->get_query_param( 'post_status', 'key' ) );
		$taxonomy         = $this->get_query_param( 'taxonomy' );
		$term             = $this->get_query_param( 'term' );
		$language         = $this->normalize_language( $this->get_query_param( 'pwbulk_lang' ) );
		$parent           = $this->get_query_param( 'pwbulk_parent' );
		$parent           = ( 'top' === $parent || ctype_digit( $parent ) ) ? $parent : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
		$paged = ( isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ) ? max( 1, absint( wp_unslash( (string) $_GET['paged'] ) ) ) : 1;

		$filter_params     = array_filter(
			array(
				'm'             => $month,
				'post_status'   => $status,
				'taxonomy'      => $taxonomy,
				'term'          => $term,
				'pwbulk_lang'   => $language,
				'pwbulk_parent' => $parent,
			),
			static fn( string $v ): bool => '' !== $v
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

		$fields        = $this->field_registry->get_fields( $post_type );
		$active_fields = $this->get_active_fields( $fields, $requested_fields, $known_fields );
		$active_types  = array_column( $active_fields, 'field_type' );
		$needs_meta    = has_action( 'pwbulk_after_field_input' ) || in_array( 'meta', $active_types, true ) || in_array( 'display', $active_types, true );
		$needs_terms   = in_array( 'taxonomy', $active_types, true ) || str_contains( (string) get_option( 'permalink_structure' ), '%category%' );
		$per_page      = 100;
		$query_result  = $this->editor_query->query_posts( $post_type, $post_ids, $month, $status, $taxonomy, $term, $language, $parent, $paged, $per_page, $needs_meta, $needs_terms );

		printf( '<div class="wrap"><h1 class="wp-heading-inline">%s</h1><hr class="wp-header-end">', esc_html__( 'Bulk Editor', 'presswow-bulkedit' ) );
		if ( empty( $post_ids ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside get_filter_form_html().
			echo '<div class="pwbulk-filters">' . $this->get_filter_form_html( $post_type, $month, $status, $taxonomy, $term, $language, $parent, array_column( $active_fields, 'key' ), array_column( $fields, 'key' ) ) . '</div>';
		}
		$this->render_field_toggle( $fields, $active_fields, $post_type, $post_ids, $filter_params );
		$this->table_renderer->render( $query_result, $active_fields, $paged, $per_page, $pagination_params );
		echo '</div>';
	}

	/**
	 * @param array<int, string> $active_field_keys Active column keys before the switch.
	 * @param array<int, string> $known_field_keys  All column keys available before the switch.
	 */
	public function get_refreshed_filter_form_html( string $post_type, string $status, string $language, array $active_field_keys = array(), array $known_field_keys = array() ): string {
		return $this->get_filter_form_html( $this->normalize_post_type( $post_type ), '', $this->normalize_status( $status ), '', '', $this->normalize_language( $language ), '', $active_field_keys, $known_field_keys );
	}

	/**
	 * @param array<int, string> $active_field_keys Currently active column keys.
	 * @param array<int, string> $known_field_keys  All available column keys when the selection was made.
	 */
	private function get_filter_form_html( string $post_type, string $month, string $status, string $taxonomy, string $term, string $language, string $parent_filter, array $active_field_keys = array(), array $known_field_keys = array() ): string {
		$pt_options = array();
		foreach ( Field_Registry::get_supported_post_type_objects() as $pt ) {
			$pt_options[ $pt->name ] = (string) $pt->labels->name;
		}
		$month_options = array( '' => __( 'All dates', 'presswow-bulkedit' ) );
		foreach ( $this->editor_query->get_available_months( $post_type ) as $m ) {
			/* translators: 1: Month name, 2: Year */
			$month_options[ sprintf( '%04d%02d', $m['year'], $m['month'] ) ] = sprintf( __( '%1$s %2$d', 'presswow-bulkedit' ), $GLOBALS['wp_locale']->get_month( str_pad( (string) $m['month'], 2, '0', STR_PAD_LEFT ) ), $m['year'] );
		}

		ob_start();
		printf( '<form method="get" action="%s" class="pwbulk-filters__form"><input type="hidden" name="page" value="pwbulk-editor">', esc_url( admin_url( 'tools.php' ) ) );
		$this->render_hidden_inputs( 'fields[]', $active_field_keys );
		$this->render_hidden_inputs( 'known_fields[]', $known_field_keys );

		$this->render_select( 'pwbulk-post-type', 'pwbulk_type', __( 'Post Type', 'presswow-bulkedit' ), $pt_options, $post_type );
		$this->render_select(
			'pwbulk-post-status',
			'post_status',
			__( 'Filter by status', 'presswow-bulkedit' ),
			array(
				''        => __( 'All statuses', 'presswow-bulkedit' ),
				'publish' => __( 'Published', 'presswow-bulkedit' ),
				'draft'   => __( 'Draft', 'presswow-bulkedit' ),
				'pending' => __( 'Pending', 'presswow-bulkedit' ),
				'future'  => __( 'Scheduled', 'presswow-bulkedit' ),
				'private' => __( 'Private', 'presswow-bulkedit' ),
				'trash'   => __( 'Trash', 'presswow-bulkedit' ),
			),
			$status
		);
		$this->render_select( 'pwbulk-month', 'm', __( 'Filter by date', 'presswow-bulkedit' ), $month_options, $month );

		$languages = $this->editor_query->get_languages();
		if ( ! empty( $languages ) ) {
			$lang_opts = array(
				''    => __( 'Current language', 'presswow-bulkedit' ),
				'all' => __( 'All languages', 'presswow-bulkedit' ),
			) + $languages;
			$this->render_select( 'pwbulk-language', 'pwbulk_lang', __( 'Filter by language', 'presswow-bulkedit' ), $lang_opts, $language );
		}

		if ( is_post_type_hierarchical( $post_type ) ) {
			$parent_opts = array(
				''    => __( 'All parents', 'presswow-bulkedit' ),
				'top' => __( 'Top level only', 'presswow-bulkedit' ),
			);
			foreach ( $this->editor_query->get_parent_options( $post_type ) as $id => $title ) {
				$parent_opts[ (string) $id ] = $title;
			}
			$this->render_select( 'pwbulk-parent', 'pwbulk_parent', __( 'Filter by parent', 'presswow-bulkedit' ), $parent_opts, $parent_filter );
		}

		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( ! $tax instanceof WP_Taxonomy || ! $tax->show_ui ) {
				continue;
			}
			$sorted_terms = $this->table_renderer->get_sorted_taxonomy_terms( $tax->name );
			if ( empty( $sorted_terms ) ) {
				continue;
			}
			$is_selected = $taxonomy === $tax->name;
			if ( $is_selected ) {
				printf( '<input type="hidden" name="taxonomy" value="%s">', esc_attr( $tax->name ) );
			}
			/* translators: %s: Taxonomy name */
			$tax_opts = array( '' => sprintf( __( 'All %s', 'presswow-bulkedit' ), $tax->labels->name ) );
			foreach ( $sorted_terms as $entry ) {
				$tax_opts[ $entry['term']->slug ] = sprintf( '%s%s (%d)', str_repeat( "\xC2\xA0\xC2\xA0", $entry['depth'] ), $entry['term']->name, $entry['term']->count );
			}
			$this->render_select(
				'pwbulk-tax-' . $tax->name,
				$is_selected ? 'term' : '',
				(string) $tax->labels->name,
				$tax_opts,
				$is_selected ? $term : '',
				array(
					'class'         => 'pwbulk-filters__select pwbulk-filters__taxonomy-select',
					'data-taxonomy' => $tax->name,
				)
			);
		}

		printf( '<input type="submit" name="filter_action" id="filter_action" class="button button-secondary" value="%s"></form>', esc_attr__( 'Apply Filters', 'presswow-bulkedit' ) );
		return (string) ob_get_clean();
	}

	/**
	 * @param array<string, string> $options Option value => label map.
	 * @param array<string, string> $attrs   Optional extra attributes on `<select>`.
	 */
	private function render_select( string $id, string $name, string $label, array $options, string $selected, array $attrs = array() ): void {
		$attrs['id']    = $id;
		$attrs['class'] = $attrs['class'] ?? 'pwbulk-filters__select';
		if ( '' !== $name ) {
			$attrs['name'] = $name;
		}
		printf( '<label for="%s" class="screen-reader-text">%s</label><select', esc_attr( $id ), esc_html( $label ) );
		foreach ( $attrs as $k => $v ) {
			printf( ' %s="%s"', esc_attr( $k ), esc_attr( $v ) );
		}
		echo '>';
		Editor_Table_Renderer::render_select_options( $options, $selected );
		echo '</select>';
	}

	/** @param array<int, string> $values */
	private function render_hidden_inputs( string $name, array $values ): void {
		foreach ( $values as $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/**
	 * @param array<int, FieldDefinition> $fields
	 * @param array<int, FieldDefinition> $active_fields
	 * @param array<int, int>             $post_ids
	 * @param array<string, string>       $filter_params
	 */
	private function render_field_toggle( array $fields, array $active_fields, string $post_type, array $post_ids, array $filter_params ): void {
		$active_map = array_flip( array_column( $active_fields, 'key' ) );
		printf(
			'<details class="pwbulk-field-toggle" open><summary class="pwbulk-field-toggle__header"><span class="pwbulk-field-toggle__title">%s</span><span class="pwbulk-field-toggle__arrow dashicons dashicons-arrow-down-alt2"></span></summary>'
			. '<div class="pwbulk-field-toggle__body"><form method="get" action="%s" class="pwbulk-field-toggle__form">'
			. '<input type="hidden" name="page" value="pwbulk-editor"><input type="hidden" name="pwbulk_type" value="%s">',
			esc_html__( 'Field Selection', 'presswow-bulkedit' ),
			esc_url( admin_url( 'tools.php' ) ),
			esc_attr( $post_type )
		);
		$this->render_hidden_inputs( 'known_fields[]', array_column( $fields, 'key' ) );
		if ( ! empty( $post_ids ) ) {
			printf( '<input type="hidden" name="post_ids" value="%s">', esc_attr( implode( ',', $post_ids ) ) );
		}
		foreach ( $filter_params as $param => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $param ), esc_attr( $value ) );
		}
		echo '<div class="pwbulk-field-toggle__grid">';
		foreach ( $fields as $field ) {
			printf( '<label class="pwbulk-field-toggle__item"><input type="checkbox" name="fields[]" value="%s"%s>%s</label>', esc_attr( $field['key'] ), isset( $active_map[ $field['key'] ] ) ? ' checked="checked"' : '', esc_html( $field['name'] ) );
		}
		echo '</div>';
		submit_button( __( 'Update Columns', 'presswow-bulkedit' ), 'secondary', 'update_fields', false );
		echo '</form></div></details>';
	}

	private function normalize_post_type( string $post_type ): string {
		return ( '' !== $post_type && Field_Registry::is_supported_post_type( $post_type ) ) ? $post_type : 'post';
	}

	private function normalize_status( string $status ): string {
		return in_array( $status, Editor_Query::FILTERABLE_POST_STATUSES, true ) ? $status : '';
	}

	private function normalize_language( string $language ): string {
		return ( '' === $language || 'all' === $language || array_key_exists( $language, $this->editor_query->get_languages() ) ) ? $language : '';
	}

	private function get_query_param( string $param, string $type = 'text' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameters for admin table view.
		if ( ! isset( $_GET[ $param ] ) || ! is_scalar( $_GET[ $param ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized immediately on return.
		$value = wp_unslash( (string) $_GET[ $param ] );
		return 'key' === $type ? sanitize_key( $value ) : sanitize_text_field( $value );
	}

	/** @return array<int, string>|null */
	private function get_query_array_param( string $param ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameters for admin table view.
		if ( ! isset( $_GET[ $param ] ) || ! is_array( $_GET[ $param ] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Post_Updater::sanitize_string_array().
		return Post_Updater::sanitize_string_array( wp_unslash( $_GET[ $param ] ) );
	}

	/**
	 * @param array<int, FieldDefinition> $fields
	 * @param array<int, string>|null     $requested_fields
	 * @param array<int, string>|null     $known_fields
	 * @return array<int, FieldDefinition>
	 */
	private function get_active_fields( array $fields, ?array $requested_fields, ?array $known_fields ): array {
		if ( null !== $requested_fields ) {
			$req   = array_flip( $requested_fields );
			$known = null !== $known_fields ? array_flip( $known_fields ) : null;
			$pick  = array_values( array_filter( $fields, static fn( array $f ): bool => isset( $req[ $f['key'] ] ) || ( null !== $known && ! isset( $known[ $f['key'] ] ) && true === $f['default'] ) ) );
			if ( ! empty( $pick ) ) {
				return $pick;
			}
		}
		return array_values( array_filter( $fields, static fn( array $f ): bool => true === $f['default'] ) );
	}
}
