<?php
/**
 * Editable table, cell control, and pagination renderer for the bulk editor.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;
use PressWOW\BulkEdit\Services\Post_Updater;
use WP_Post;
use WP_Query;
use WP_Term;
use WP_User;

/**
 * Renders the bulk editor data table, inline cell inputs, and pagination links.
 *
 * @phpstan-import-type FieldDefinition from Field_Registry
 * @phpstan-type TaxonomyTermEntry array{term: WP_Term, depth: int}
 * @phpstan-type CharRecRange array{0: int, 1: int|null}
 * @phpstan-type CharRecConfig array{optimalLabel: string, buckets: array<string, list<CharRecRange>>, attr: string}
 * @phpstan-type DropdownItem array{value: string, attr: string, label_html: string, pad: string}
 */
final class Editor_Table_Renderer {

	public const TAXONOMY_TERMS_LIMIT = 500;

	/** @var array<int, string> */
	private const CHAR_REC_BUCKETS = array( 'red', 'yellow', 'green' );

	/** @var array<int, string>|null */
	private ?array $author_cache = null;

	/** @var array<int, string|null> */
	private array $missing_author_cache = array();

	/** @var array<string, array<int, TaxonomyTermEntry>> */
	private array $taxonomy_terms_cache = array();

	/** @var array<string, CharRecConfig|null> */
	private array $char_rec_cache = array();

	/** @var array<string, bool> */
	private array $can_publish_cache = array();

	/** @var array<string, list<DropdownItem>> */
	private array $dropdown_items_cache = array();

	/** @param array<int|string, string> $options */
	public static function render_select_options( array $options, string $selected ): void {
		foreach ( $options as $opt_value => $opt_label ) {
			$val = (string) $opt_value;
			printf( '<option value="%s"%s>%s</option>', esc_attr( $val ), selected( $selected, $val, false ), esc_html( $opt_label ) );
		}
	}

	/**
	 * @param array<int, FieldDefinition>              $active_fields     Active field definitions.
	 * @param array<string, string|array<int, string>> $pagination_params Base query arguments preserved in pagination links.
	 */
	public function render( WP_Query $query, array $active_fields, int $paged, int $per_page, array $pagination_params = array() ): void {
		$this->char_rec_cache       = array();
		$this->can_publish_cache    = array();
		$this->dropdown_items_cache = array();

		if ( ! $query->have_posts() ) {
			printf( '<div class="pwbulk-no-results"><p>%s</p></div>', esc_html__( 'No posts found matching your filters.', 'presswow-bulkedit' ) );
			return;
		}

		$total_posts    = $query->found_posts;
		$total_pages    = $query->max_num_pages;
		$active_json    = wp_json_encode( array_column( $active_fields, 'key' ) );
		$has_after_hook = has_action( 'pwbulk_after_field_input' );

		$this->render_pagination( $total_posts, $total_pages, $paged, $per_page, $pagination_params );
		printf(
			'<div class="pwbulk-table-wrap"><table class="pwbulk-table wp-list-table widefat striped" data-active-fields="%s"><thead><tr><th class="pwbulk-table__col-id">%s</th>',
			esc_attr( false !== $active_json ? $active_json : '[]' ),
			esc_html__( 'ID', 'presswow-bulkedit' )
		);
		foreach ( $active_fields as $field ) {
			printf( '<th class="pwbulk-table__col-%s">%s</th>', esc_attr( $field['key'] ), esc_html( $field['name'] ) );
		}
		echo '</tr></thead><tbody>';

		while ( $query->have_posts() ) {
			$query->the_post();
			$post = get_post();
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$id          = $post->ID;
			$edit_link   = get_edit_post_link( $id );
			$delete_link = get_delete_post_link( $id );
			$view_link   = get_permalink( $id );
			$has_edit    = is_string( $edit_link ) && '' !== $edit_link;

			printf( '<tr data-post-id="%d"><td class="pwbulk-table__col-id"><strong>', absint( $id ) );
			if ( $has_edit ) {
				printf( '<a href="%s" target="_blank">%d</a>', esc_url( $edit_link ), absint( $id ) );
			} else {
				echo absint( $id );
			}
			echo '</strong><div class="pwbulk-row-actions">';
			if ( $has_edit ) {
				printf( '<span class="edit"><a href="%s" target="_blank">%s</a></span>', esc_url( $edit_link ), esc_html__( 'Edit', 'presswow-bulkedit' ) );
			}
			if ( is_string( $delete_link ) && '' !== $delete_link ) {
				printf( ' | <span class="trash"><a href="%s" class="submitdelete">%s</a></span>', esc_url( $delete_link ), esc_html__( 'Trash', 'presswow-bulkedit' ) );
			}
			echo '<br>';
			if ( is_string( $view_link ) && '' !== $view_link ) {
				printf( '<span class="view"><a href="%s" target="_blank">%s</a></span>', esc_url( $view_link ), esc_html__( 'View', 'presswow-bulkedit' ) );
			}
			printf( ' | <span class="quick-view"><a href="#" class="pwbulk-quick-view-trigger" data-post-id="%d">%s</a></span></div></td>', absint( $id ), esc_html__( 'Quick View', 'presswow-bulkedit' ) );

			foreach ( $active_fields as $field ) {
				printf( '<td class="pwbulk-table__cell" data-field-key="%s">', esc_attr( $field['key'] ) );
				$this->render_cell( $post, $field, $has_after_hook );
				echo '</td>';
			}
			echo '</tr>';
		}

		echo '</tbody></table></div>';
		wp_reset_postdata();
		$this->render_pagination( $total_posts, $total_pages, $paged, $per_page, $pagination_params );
	}

	/** @return array<int, TaxonomyTermEntry> */
	public function get_sorted_taxonomy_terms( string $taxonomy, int $limit = self::TAXONOMY_TERMS_LIMIT ): array {
		$limit     = max( 1, $limit );
		$cache_key = $taxonomy . ':' . $limit;
		if ( ! isset( $this->taxonomy_terms_cache[ $cache_key ] ) ) {
			$raw                                      = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'number'     => $limit,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);
			$terms                                    = is_array( $raw ) ? array_values( array_filter( $raw, static fn( mixed $t ): bool => $t instanceof WP_Term ) ) : array();
			$this->taxonomy_terms_cache[ $cache_key ] = self::sort_terms_hierarchically( $terms );
		}
		return $this->taxonomy_terms_cache[ $cache_key ];
	}

	/**
	 * Sort terms hierarchically (alphabetically per level), breaking parent cycles via a visited set.
	 *
	 * @param array<int, WP_Term> $terms Flat array of term objects.
	 * @return array<int, TaxonomyTermEntry>
	 */
	public static function sort_terms_hierarchically( array $terms ): array {
		$by_id    = array();
		$children = array();
		foreach ( $terms as $term ) {
			$by_id[ $term->term_id ] = $term;
		}
		foreach ( $terms as $term ) {
			$parent                = (int) $term->parent;
			$parent                = ( $parent === $term->term_id || ( $parent > 0 && ! isset( $by_id[ $parent ] ) ) ) ? 0 : $parent;
			$children[ $parent ][] = $term->term_id;
		}
		$by_name = static fn( int $a, int $b ): int => strnatcasecmp( $by_id[ $a ]->name, $by_id[ $b ]->name );
		foreach ( $children as &$ids ) {
			usort( $ids, $by_name );
		}
		unset( $ids );

		$result  = array();
		$visited = array();
		$visit   = static function ( int $term_id, int $depth ) use ( &$visit, &$children, &$by_id, &$result, &$visited ): void {
			if ( isset( $visited[ $term_id ] ) ) {
				return;
			}
			$visited[ $term_id ] = true;
			$result[]            = array(
				'term'  => $by_id[ $term_id ],
				'depth' => $depth,
			);
			foreach ( $children[ $term_id ] ?? array() as $child_id ) {
				$visit( $child_id, $depth + 1 );
			}
		};

		foreach ( $children[0] ?? array() as $root_id ) {
			$visit( $root_id, 0 );
		}
		if ( count( $visited ) < count( $by_id ) ) {
			$remaining = array_values( array_diff( array_keys( $by_id ), array_keys( $visited ) ) );
			usort( $remaining, $by_name );
			foreach ( $remaining as $term_id ) {
				$visit( $term_id, 0 );
			}
		}
		return $result;
	}

	private static function data_attrs( int $post_id, string $key, string $field_type ): string {
		return sprintf( 'data-post-id="%d" data-field-key="%s" data-field-type="%s"', absint( $post_id ), esc_attr( $key ), esc_attr( $field_type ) );
	}

	/** @param FieldDefinition $field */
	private function render_cell( WP_Post $post, array $field, bool $has_after_hook ): void {
		$field_type = $field['field_type'];
		$key        = $field['key'];
		$type       = $field['type'];

		if ( 'display' === $field_type ) {
			if ( 'thumbnail' === $type ) {
				echo wp_get_attachment_image( $post->ID, 'thumbnail', true, array( 'class' => 'pwbulk-thumbnail' ) );
			}
			return;
		}
		if ( 'taxonomy' === $field_type ) {
			$this->render_taxonomy_cell( $post, $field );
			return;
		}
		if ( 'post_field' !== $field_type && 'meta' !== $field_type ) {
			return;
		}

		$is_meta = 'meta' === $field_type;
		$value   = $is_meta ? get_post_meta( $post->ID, $key, true ) : ( $post->$key ?? '' );
		$attrs   = self::data_attrs( $post->ID, $key, $field_type );

		if ( $is_meta && 'multi_select' === $type ) {
			$this->render_multi_select_meta_cell( $post, $field, $value );
			return;
		}
		if ( 'select' === $type ) {
			$this->render_select_cell( $post, $field, $value, $attrs );
			return;
		}
		if ( $is_meta && 'checkbox' === $type ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and checked() are escaped.
			printf( '<input type="checkbox" class="pwbulk-field" %s %s value="1">', $attrs, checked( (bool) $value, true, false ) );
			return;
		}

		$input_type = match ( $type ) {
			'datetime'                               => 'datetime-local',
			'number', 'date', 'time', 'url', 'email' => $is_meta ? $type : 'text',
			default                                  => 'textarea' === $type ? 'textarea' : 'text',
		};
		$str_val  = (string) $value;
		$char_rec = ( $is_meta || 'text' === $input_type || 'textarea' === $input_type ) ? $this->get_char_rec_config( $field ) : null;
		$rec_attr = $char_rec['attr'] ?? '';

		if ( 'text' === $input_type || 'textarea' === $input_type ) {
			$single = 'text' === $input_type;
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $rec_attr are pre-escaped.
			printf( '<textarea class="%s" %s rows="%d"%s>%s</textarea>', $single ? 'pwbulk-field pwbulk-field--singleline' : 'pwbulk-field', $attrs, $single ? 1 : 4, $rec_attr, esc_textarea( $str_val ) );
			$this->render_field_input_extras( $post, $field, $str_val, $char_rec, $has_after_hook );
			return;
		}

		$formatted = ( ! $is_meta && 'datetime-local' === $input_type ) ? str_replace( ' ', 'T', substr( $str_val, 0, 16 ) ) : $str_val;
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $rec_attr are pre-escaped.
		printf( '<input type="%s" class="pwbulk-field" %s value="%s"%s>', esc_attr( $input_type ), $attrs, esc_attr( $formatted ), $rec_attr );
		if ( $is_meta ) {
			$this->render_field_input_extras( $post, $field, $str_val, $char_rec, $has_after_hook );
		}
	}

	/** @param FieldDefinition $field */
	private function render_select_cell( WP_Post $post, array $field, mixed $value, string $attrs ): void {
		$options = $field['options'] ?? array();
		if ( 'post_author' === $field['key'] ) {
			$options   = $this->get_author_options();
			$author_id = is_scalar( $value ) ? absint( $value ) : 0;
			$label     = ( $author_id > 0 && ! array_key_exists( $author_id, $options ) ) ? $this->get_missing_author_label( $author_id ) : null;
			if ( null !== $label ) {
				$options = array( $author_id => $label ) + $options;
			}
		} elseif ( 'post_status' === $field['key'] ) {
			if ( ! $this->can_publish( $post->post_type ) ) {
				unset( $options['publish'], $options['future'], $options['private'] );
			}
			$current = is_scalar( $value ) ? (string) $value : '';
			if ( '' !== $current && ! array_key_exists( $current, $options ) ) {
				$status_obj = get_post_status_object( $current );
				$options    = array( $current => $status_obj ? $status_obj->label : $current ) + $options;
			}
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in data_attrs().
		printf( '<select class="pwbulk-field" %s>', $attrs );
		self::render_select_options( $options, (string) $value );
		echo '</select>';
	}

	/** @param FieldDefinition $field */
	private function render_taxonomy_cell( WP_Post $post, array $field ): void {
		$taxonomy  = $field['key'];
		$raw_terms = get_the_terms( $post->ID, $taxonomy );
		$terms     = is_array( $raw_terms ) ? $raw_terms : array();

		if ( 'taxonomy_hierarchical' !== $field['type'] ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in data_attrs().
			printf( '<textarea class="pwbulk-field pwbulk-field--singleline pwbulk-field--tags" %s rows="1" placeholder="%s">%s</textarea>', self::data_attrs( $post->ID, $taxonomy, 'taxonomy' ), esc_attr__( 'Comma-separated terms', 'presswow-bulkedit' ), esc_textarea( implode( ', ', wp_list_pluck( $terms, 'name' ) ) ) );
			return;
		}

		$cache_key = 'tax:' . $taxonomy;
		if ( ! isset( $this->dropdown_items_cache[ $cache_key ] ) ) {
			$this->dropdown_items_cache[ $cache_key ] = array_map(
				static fn( array $e ): array => array(
					'value'      => (string) $e['term']->term_id,
					'attr'       => esc_attr( (string) $e['term']->term_id ),
					'label_html' => esc_html( $e['term']->name ),
					'pad'        => $e['depth'] > 0 ? ' style="padding-left: ' . ( $e['depth'] * 16 ) . 'px"' : '',
				),
				$this->get_sorted_taxonomy_terms( $taxonomy )
			);
		}
		$names = wp_list_pluck( $terms, 'name' );
		$this->render_dropdown_cell( $post->ID, $taxonomy, 'taxonomy', ! empty( $names ) ? implode( ', ', $names ) : '—', '—', $this->dropdown_items_cache[ $cache_key ], array_map( 'strval', wp_list_pluck( $terms, 'term_id' ) ) );
	}

	/** @param FieldDefinition $field */
	private function render_multi_select_meta_cell( WP_Post $post, array $field, mixed $value ): void {
		$options     = is_array( $field['options'] ?? null ) ? $field['options'] : array();
		$current     = Post_Updater::sanitize_string_array( $value );
		$empty_label = is_scalar( $field['empty_label'] ?? null ) && '' !== (string) $field['empty_label'] ? (string) $field['empty_label'] : '—';
		$cache_key   = 'meta:' . $field['key'];

		if ( ! isset( $this->dropdown_items_cache[ $cache_key ] ) ) {
			$items = array();
			foreach ( $options as $opt_val => $opt_lbl ) {
				$val     = (string) $opt_val;
				$items[] = array(
					'value'      => $val,
					'attr'       => esc_attr( $val ),
					'label_html' => esc_html( (string) $opt_lbl ),
					'pad'        => '',
				);
			}
			$this->dropdown_items_cache[ $cache_key ] = $items;
		}

		$labels = array_map( static fn( string $v ): string => ( isset( $options[ $v ] ) && is_scalar( $options[ $v ] ) ) ? (string) $options[ $v ] : $v, $current );
		$this->render_dropdown_cell( $post->ID, $field['key'], 'meta', ! empty( $labels ) ? implode( ', ', $labels ) : $empty_label, $empty_label, $this->dropdown_items_cache[ $cache_key ], $current, Post_Updater::get_multi_select_allowed_operations( $field ) );
		do_action( 'pwbulk_after_field_input', $post, $field );
	}

	/**
	 * @param list<DropdownItem> $items
	 * @param array<int, string> $selected
	 * @param array<int, string> $operations
	 */
	private function render_dropdown_cell( int $post_id, string $field_key, string $field_type, string $display, string $empty_label, array $items, array $selected, array $operations = array() ): void {
		$safe_key     = sanitize_html_class( $field_key );
		$popover_id   = "pwbulk-pop-{$post_id}-{$field_type}-{$safe_key}";
		$selected_map = array_flip( $selected );
		$default_op   = $operations[0] ?? '';
		$op_attr      = '' !== $default_op ? sprintf( ' data-operation="%s"', esc_attr( $default_op ) ) : '';

		printf(
			'<div class="pwbulk-dropdown" %s data-empty-label="%s"%s><button type="button" class="pwbulk-dropdown__trigger" popovertarget="%s" title="%s"><span class="pwbulk-dropdown__label">%s</span><span class="dashicons dashicons-arrow-down-alt2"></span></button><div id="%s" class="pwbulk-dropdown__panel" popover="auto">',
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in data_attrs().
			self::data_attrs( $post_id, $field_key, $field_type ),
			esc_attr( $empty_label ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above via esc_attr().
			$op_attr,
			esc_attr( $popover_id ),
			esc_attr( $display ),
			esc_html( $display ),
			esc_attr( $popover_id )
		);

		if ( count( $operations ) > 1 ) {
			$op_id      = "pwbulk-op-{$post_id}-{$safe_key}";
			$op_labels  = array(
				'set'    => __( 'Set exactly these values', 'presswow-bulkedit' ),
				'add'    => __( 'Add these values', 'presswow-bulkedit' ),
				'remove' => __( 'Remove these values', 'presswow-bulkedit' ),
			);
			$op_options = array();
			foreach ( $operations as $operation ) {
				if ( isset( $op_labels[ $operation ] ) ) {
					$op_options[ $operation ] = $op_labels[ $operation ];
				}
			}
			printf( '<div class="pwbulk-dropdown__operations"><label class="pwbulk-dropdown__operations-label" for="%s">%s</label><select id="%s" class="pwbulk-dropdown__operation">', esc_attr( $op_id ), esc_html__( 'Operation', 'presswow-bulkedit' ), esc_attr( $op_id ) );
			self::render_select_options( $op_options, $default_op );
			echo '</select></div>';
		}

		foreach ( $items as $item ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped once per column in dropdown_items_cache.
			printf( '<label class="pwbulk-dropdown__item"%s><input type="checkbox" value="%s"%s>%s</label>', $item['pad'], $item['attr'], isset( $selected_map[ $item['value'] ] ) ? ' checked="checked"' : '', $item['label_html'] );
		}
		echo '</div></div>';
	}

	/**
	 * @param FieldDefinition    $field
	 * @param CharRecConfig|null $char_rec
	 */
	private function render_field_input_extras( WP_Post $post, array $field, string $value, ?array $char_rec, bool $has_after_hook ): void {
		$action_markup = '';
		if ( $has_after_hook ) {
			ob_start();
			do_action( 'pwbulk_after_field_input', $post, $field );
			$action_markup = trim( (string) ob_get_clean() );
		}
		if ( null === $char_rec && '' === $action_markup ) {
			return;
		}
		echo '<div class="pwbulk-field__extras">';
		if ( null !== $char_rec ) {
			$count  = mb_strlen( $value );
			$bucket = null;
			foreach ( $char_rec['buckets'] as $name => $ranges ) {
				foreach ( $ranges as [ $min, $max ] ) {
					if ( $count >= $min && ( null === $max || $count <= $max ) ) {
						$bucket = $name;
						break 2;
					}
				}
			}
			printf(
				'<span class="%s" aria-live="polite"><span class="pwbulk-character-recommendation__current">%d</span>/<span class="pwbulk-character-recommendation__optimal">%s</span></span>',
				esc_attr( 'pwbulk-character-recommendation' . ( null !== $bucket ? ' pwbulk-character-recommendation--' . $bucket : '' ) ),
				absint( $count ),
				esc_html( $char_rec['optimalLabel'] )
			);
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hook callbacks escape their own markup.
		echo $action_markup . '</div>';
	}

	/**
	 * @param array<string, mixed> $field
	 * @return CharRecConfig|null
	 */
	private function get_char_rec_config( array $field ): ?array {
		$cache_key = null;
		if ( is_string( $field['field_type'] ?? null ) && is_string( $field['key'] ?? null ) && '' !== $field['key'] ) {
			$cache_key = $field['field_type'] . ':' . $field['key'];
			if ( array_key_exists( $cache_key, $this->char_rec_cache ) ) {
				return $this->char_rec_cache[ $cache_key ];
			}
		}

		$resolved = null;
		$raw      = $field['character_recommendations'] ?? null;
		if ( in_array( sanitize_key( (string) ( $field['type'] ?? '' ) ), array( 'text', 'textarea', 'url', 'email' ), true ) && is_array( $raw ) && is_array( $raw['buckets'] ?? null ) ) {
			$buckets = array();
			foreach ( $raw['buckets'] as $bucket => $rules ) {
				$name = sanitize_key( (string) $bucket );
				if ( in_array( $name, self::CHAR_REC_BUCKETS, true ) && is_array( $rules ) ) {
					$ranges = array_values( array_filter( array_map( array( $this, 'normalize_char_rule' ), $rules ) ) );
					if ( ! empty( $ranges ) ) {
						$buckets[ $name ] = $ranges;
					}
				}
			}
			if ( ! empty( $buckets ) ) {
				$opt     = $raw['optimal'] ?? null;
				$raw_lbl = is_scalar( $opt ) ? (string) $opt : ( is_array( $opt ) && is_scalar( $opt['label'] ?? null ) ? (string) $opt['label'] : '' );
				$label   = '' !== trim( $raw_lbl ) ? sanitize_text_field( $raw_lbl ) : '';
				if ( '' === $label && ! empty( $buckets['green'][0] ) ) {
					[ $min, $max ] = $buckets['green'][0];
					$label         = match ( true ) {
						null === $max => $min . '+',
						$min === $max => (string) $min,
						0 === $min    => '<=' . $max,
						default       => $min . '-' . $max,
					};
				}
				if ( '' !== $label ) {
					$json     = wp_json_encode( $buckets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
					$resolved = array(
						'optimalLabel' => $label,
						'buckets'      => $buckets,
						'attr'         => false !== $json ? sprintf( ' data-character-recommendations="%s"', esc_attr( $json ) ) : '',
					);
				}
			}
		}

		if ( null !== $cache_key ) {
			$this->char_rec_cache[ $cache_key ] = $resolved;
		}
		return $resolved;
	}

	/** @return CharRecRange|null */
	private function normalize_char_rule( mixed $rule ): ?array {
		if ( ! is_array( $rule ) ) {
			return null;
		}
		$num = static fn( mixed $v ): ?int => ( is_scalar( $v ) && '' !== (string) $v && is_numeric( (string) $v ) ) ? max( 0, (int) $v ) : null;
		$op  = is_scalar( $rule['operator'] ?? null ) ? sanitize_key( (string) $rule['operator'] ) : '';
		$val = $num( $rule['value'] ?? null );
		$min = $num( $rule['min'] ?? null );
		$max = $num( $rule['max'] ?? null );
		$op  = '' !== $op ? $op : match ( true ) {
			null !== $min && null !== $max => 'between',
			null !== $min                  => 'gte',
			null !== $max                  => 'lte',
			null !== $val                  => 'eq',
			default                        => '',
		};
		$val ??= match ( $op ) {
			'gt', 'gte' => $min,
			'lt', 'lte' => $max,
			default     => null,
		};

		return match ( $op ) {
			'lt'      => ( null !== $val && $val > 0 ) ? array( 0, $val - 1 ) : null,
			'lte'     => null !== $val ? array( 0, $val ) : null,
			'gt'      => null !== $val ? array( $val + 1, null ) : null,
			'gte'     => null !== $val ? array( $val, null ) : null,
			'eq'      => null !== $val ? array( $val, $val ) : null,
			'between' => ( null !== $min && null !== $max ) ? array( min( $min, $max ), max( $min, $max ) ) : null,
			default   => null,
		};
	}

	/** @param array<string, string|array<int, string>> $base_params */
	private function render_pagination( int $total_posts, int $total_pages, int $paged, int $per_page, array $base_params ): void {
		echo '<div class="pwbulk-pagination"><span class="pwbulk-pagination__info">';
		if ( $total_pages <= 1 ) {
			/* translators: %d: Total number of posts */
			printf( esc_html__( '%d posts', 'presswow-bulkedit' ), absint( $total_posts ) );
			echo '</span></div>';
			return;
		}
		/* translators: 1: Start number, 2: End number, 3: Total number */
		printf( esc_html__( 'Showing %1$d–%2$d of %3$d posts', 'presswow-bulkedit' ), absint( ( ( $paged - 1 ) * $per_page ) + 1 ), absint( min( $paged * $per_page, $total_posts ) ), absint( $total_posts ) );
		echo '</span>';
		$base_url      = admin_url( 'tools.php' );
		$strip_request = static fn(): string => explode( '?', $base_url, 2 )[0];
		add_filter( 'get_pagenum_link', $strip_request, PHP_INT_MAX );
		try {
			$links = paginate_links(
				array(
					'base'      => $base_url . '%_%',
					'format'    => '?paged=%#%',
					'add_args'  => urlencode_deep( $base_params ),
					'current'   => $paged,
					'total'     => $total_pages,
					'mid_size'  => 2,
					'end_size'  => 1,
					'prev_text' => '&laquo; ' . __( 'Prev', 'presswow-bulkedit' ),
					'next_text' => __( 'Next', 'presswow-bulkedit' ) . ' &raquo;',
				)
			);
		} finally {
			remove_filter( 'get_pagenum_link', $strip_request, PHP_INT_MAX );
		}
		if ( is_string( $links ) && '' !== $links ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core paginate_links() escapes URLs and markup.
			echo '<span class="pwbulk-pagination__links">' . $links . '</span>';
		}
		echo '</div>';
	}

	private function can_publish( string $post_type ): bool {
		if ( ! array_key_exists( $post_type, $this->can_publish_cache ) ) {
			$obj                                   = get_post_type_object( $post_type );
			$this->can_publish_cache[ $post_type ] = current_user_can( ( $obj && isset( $obj->cap->publish_posts ) ) ? (string) $obj->cap->publish_posts : 'publish_posts' );
		}
		return $this->can_publish_cache[ $post_type ];
	}

	/** @return array<int, string> */
	private function get_author_options(): array {
		if ( null === $this->author_cache ) {
			$options = array();
			$users   = get_users(
				array(
					'capability' => array( 'edit_posts' ),
					'fields'     => array( 'ID', 'display_name' ),
					'number'     => 200,
					'orderby'    => 'display_name',
					'order'      => 'ASC',
				)
			);
			foreach ( $users as $user ) {
				if ( is_object( $user ) && isset( $user->ID, $user->display_name ) && (int) $user->ID > 0 ) {
					$options[ (int) $user->ID ] = (string) $user->display_name;
				}
			}
			$this->author_cache = $options;
		}
		return $this->author_cache;
	}

	private function get_missing_author_label( int $author_id ): ?string {
		if ( ! array_key_exists( $author_id, $this->missing_author_cache ) ) {
			$user                                     = get_userdata( $author_id );
			$this->missing_author_cache[ $author_id ] = $user instanceof WP_User ? ( '' !== $user->display_name ? $user->display_name : $user->user_login ) : null;
		}
		return $this->missing_author_cache[ $author_id ];
	}
}
