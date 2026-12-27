<?php
/**
 * Editable table, cell control, and pagination renderer for the bulk editor.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Field_Registry;
use WP_Post;
use WP_Query;
use WP_Term;
use WP_User;

/**
 * Renders the bulk editor data table, inline cell inputs, and pagination links.
 *
 * @phpstan-import-type FieldDefinition from Field_Registry
 * @phpstan-type TaxonomyTermEntry array{term: WP_Term, depth: int}
 * @phpstan-type CharacterRecommendationRule array{operator?: string, value?: int|string, min?: int|string, max?: int|string}
 */
final class Editor_Table_Renderer {

	/**
	 * Maximum number of terms loaded for taxonomy dropdowns.
	 */
	public const TAXONOMY_TERMS_LIMIT = 500;

	/**
	 * Named recommendation buckets supported by the bulk editor.
	 *
	 * @var array<int, string>
	 */
	private const CHARACTER_RECOMMENDATION_BUCKETS = array( 'red', 'yellow', 'green' );

	/**
	 * Cached author options.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $author_cache = null;

	/**
	 * Cached lookup labels for post authors outside the bounded author query.
	 *
	 * @var array<int, string|null>
	 */
	private array $missing_author_cache = array();

	/**
	 * Cached taxonomy terms (keyed by "{taxonomy}:{limit}").
	 *
	 * @var array<string, array<int, TaxonomyTermEntry>>
	 */
	private array $taxonomy_terms_cache = array();

	/**
	 * Memoized normalized character recommendations keyed by "{field_type}:{key}".
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private array $character_recommendation_config_cache = array();

	/**
	 * Memoized serialized character-recommendation HTML attribute keyed by "{field_type}:{key}".
	 *
	 * @var array<string, string>
	 */
	private array $character_recommendation_attr_cache = array();

	/**
	 * Render the data table with editable cells and pagination controls.
	 *
	 * @param WP_Query                                      $query             The posts query result.
	 * @param array<int, FieldDefinition>                   $active_fields     Active field definitions.
	 * @param int                                           $paged             Current page number.
	 * @param int                                           $per_page          Posts per page.
	 * @param array<string, string|array<int, string>>      $pagination_params Base query arguments preserved in pagination links.
	 * @return void
	 */
	public function render( WP_Query $query, array $active_fields, int $paged, int $per_page, array $pagination_params = array() ): void {
		$this->character_recommendation_config_cache = array();
		$this->character_recommendation_attr_cache   = array();

		if ( ! $query->have_posts() ) {
			?>
			<div class="pwbulk-no-results">
				<p><?php esc_html_e( 'No posts found matching your filters.', 'presswow-bulkedit' ); ?></p>
			</div>
			<?php
			return;
		}

		$total_posts = $query->found_posts;
		$total_pages = $query->max_num_pages;

		// Pagination info.
		$this->render_pagination( $total_posts, $total_pages, $paged, $per_page, $pagination_params );

		?>
		<?php
		$active_keys         = array_column( $active_fields, 'key' );
		$encoded_active_keys = wp_json_encode( $active_keys );
		?>
		<div class="pwbulk-table-wrap">
		<table class="pwbulk-table wp-list-table widefat striped" data-active-fields="<?php echo esc_attr( false !== $encoded_active_keys ? $encoded_active_keys : '[]' ); ?>">
			<thead>
				<tr>
					<th class="pwbulk-table__col-id"><?php esc_html_e( 'ID', 'presswow-bulkedit' ); ?></th>
		<?php foreach ( $active_fields as $field ) : ?>
						<th class="pwbulk-table__col-<?php echo esc_attr( $field['key'] ); ?>">
			<?php echo esc_html( $field['name'] ); ?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
		<?php while ( $query->have_posts() ) : ?>
			<?php
			$query->the_post();
			$post = get_post();
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$edit_link   = get_edit_post_link( $post->ID );
			$delete_link = get_delete_post_link( $post->ID );
			$view_link   = get_permalink( $post->ID );
			?>
					<tr data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
						<td class="pwbulk-table__col-id">
							<strong>
			<?php if ( is_string( $edit_link ) && '' !== $edit_link ) : ?>
									<a href="<?php echo esc_url( $edit_link ); ?>" target="_blank">
				<?php echo esc_html( (string) $post->ID ); ?>
									</a>
								<?php else : ?>
									<?php echo esc_html( (string) $post->ID ); ?>
								<?php endif; ?>
							</strong>
							<div class="pwbulk-row-actions">
			<?php if ( is_string( $edit_link ) && '' !== $edit_link ) : ?>
									<span class="edit">
										<a href="<?php echo esc_url( $edit_link ); ?>" target="_blank"><?php esc_html_e( 'Edit', 'presswow-bulkedit' ); ?></a>
									</span>
								<?php endif; ?>
			<?php if ( current_user_can( 'delete_post', $post->ID ) && is_string( $delete_link ) && '' !== $delete_link ) : ?>
									| <span class="trash">
										<a href="<?php echo esc_url( $delete_link ); ?>" class="submitdelete"><?php esc_html_e( 'Trash', 'presswow-bulkedit' ); ?></a>
									</span>
								<?php endif; ?>
								<br>
			<?php if ( is_string( $view_link ) && '' !== $view_link ) : ?>
									<span class="view">
										<a href="<?php echo esc_url( $view_link ); ?>" target="_blank"><?php esc_html_e( 'View', 'presswow-bulkedit' ); ?></a>
									</span>
								<?php endif; ?>
								| <span class="quick-view">
									<a href="#" class="pwbulk-quick-view-trigger" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>"><?php esc_html_e( 'Quick View', 'presswow-bulkedit' ); ?></a>
								</span>
							</div>
						</td>
			<?php foreach ( $active_fields as $field ) : ?>
							<td class="pwbulk-table__cell" data-field-key="<?php echo esc_attr( $field['key'] ); ?>">
				<?php $this->render_cell( $post, $field ); ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endwhile; ?>
			</tbody>
		</table>
		</div>
		<?php

		wp_reset_postdata();

		// Bottom pagination.
		$this->render_pagination( $total_posts, $total_pages, $paged, $per_page, $pagination_params );
	}

	/**
	 * Fetch, bound, sort, and memoize terms for a taxonomy dropdown.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @param int    $limit    Maximum number of terms to load.
	 * @return array<int, TaxonomyTermEntry>
	 */
	public function get_sorted_taxonomy_terms( string $taxonomy, int $limit = self::TAXONOMY_TERMS_LIMIT ): array {
		$limit     = max( 1, $limit );
		$cache_key = $taxonomy . ':' . $limit;

		if ( isset( $this->taxonomy_terms_cache[ $cache_key ] ) ) {
			return $this->taxonomy_terms_cache[ $cache_key ];
		}

		$raw = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => $limit,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		$terms = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $term ) {
				if ( $term instanceof WP_Term ) {
					$terms[] = $term;
				}
			}
		}

		$this->taxonomy_terms_cache[ $cache_key ] = self::sort_terms_hierarchically( $terms );

		return $this->taxonomy_terms_cache[ $cache_key ];
	}

	/**
	 * Sort terms hierarchically with alphabetical order within each level.
	 *
	 * Returns a flat list of entries where each entry contains the term object
	 * and its depth in the hierarchy. Terms whose parent is not in the set are
	 * treated as top-level, and cycles are broken safely via a visited set.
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
			$parent_id = (int) $term->parent;

			// Self-parented or orphaned terms (parent not in set) become top-level.
			if ( $parent_id === $term->term_id || ( $parent_id > 0 && ! isset( $by_id[ $parent_id ] ) ) ) {
				$parent_id = 0;
			}

			$children[ $parent_id ][] = $term->term_id;
		}

		// Sort children alphabetically at each level.
		foreach ( $children as &$child_ids ) {
			usort( $child_ids, fn( int $a, int $b ): int => strnatcasecmp( $by_id[ $a ]->name, $by_id[ $b ]->name ) );
		}
		unset( $child_ids );

		$result  = array();
		$visited = array();
		self::flatten_term_tree( 0, $children, $by_id, $result, 0, $visited );

		// Emit any disconnected term cycles safely without infinite recursion.
		if ( count( $visited ) < count( $by_id ) ) {
			$remaining_ids = array_values( array_diff( array_keys( $by_id ), array_keys( $visited ) ) );
			usort( $remaining_ids, fn( int $a, int $b ): int => strnatcasecmp( $by_id[ $a ]->name, $by_id[ $b ]->name ) );

			foreach ( $remaining_ids as $term_id ) {
				if ( isset( $visited[ $term_id ] ) ) {
					continue;
				}

				$visited[ $term_id ] = true;
				$result[]            = array(
					'term'  => $by_id[ $term_id ],
					'depth' => 0,
				);
				self::flatten_term_tree( $term_id, $children, $by_id, $result, 1, $visited );
			}
		}

		return $result;
	}

	/**
	 * Recursively flatten a term tree into a depth-annotated list.
	 *
	 * @param int                           $parent_id Current parent ID (0 for root).
	 * @param array<int, array<int, int>>   $children  Parent ID => child term IDs map.
	 * @param array<int, WP_Term>           $by_id     Term ID => term object map.
	 * @param array<int, TaxonomyTermEntry> $result    Output collector (passed by reference).
	 * @param int                           $depth     Current nesting depth.
	 * @param array<int, true>              $visited   Visited term IDs for cycle guarding (passed by reference).
	 * @return void
	 */
	private static function flatten_term_tree( int $parent_id, array &$children, array &$by_id, array &$result, int $depth, array &$visited ): void {
		if ( ! isset( $children[ $parent_id ] ) ) {
			return;
		}

		foreach ( $children[ $parent_id ] as $term_id ) {
			if ( isset( $visited[ $term_id ] ) ) {
				continue;
			}

			$visited[ $term_id ] = true;
			$result[]            = array(
				'term'  => $by_id[ $term_id ],
				'depth' => $depth,
			);
			self::flatten_term_tree( $term_id, $children, $by_id, $result, $depth + 1, $visited );
		}
	}

	/**
	 * Render an individual editable cell.
	 *
	 * @param WP_Post         $post  The post object.
	 * @param FieldDefinition $field The field definition.
	 * @return void
	 */
	private function render_cell( WP_Post $post, array $field ): void {
		match ( $field['field_type'] ) {
			'post_field' => $this->render_post_field_cell( $post, $field ),
			'taxonomy'   => $this->render_taxonomy_cell( $post, $field ),
			'meta'       => $this->render_meta_cell( $post, $field ),
			'display'    => $this->render_display_cell( $post, $field ),
			default      => null,
		};
	}

	/**
	 * Render a read-only display cell.
	 *
	 * @param WP_Post         $post  The post.
	 * @param FieldDefinition $field The field definition.
	 * @return void
	 */
	private function render_display_cell( WP_Post $post, array $field ): void {
		if ( 'thumbnail' === $field['type'] ) {
			echo wp_get_attachment_image(
				$post->ID,
				'thumbnail',
				true,
				array( 'class' => 'pwbulk-thumbnail' )
			);
		}
	}

	/**
	 * Render a cell for a core post field.
	 *
	 * @param WP_Post         $post  The post.
	 * @param FieldDefinition $field The field definition.
	 * @return void
	 */
	private function render_post_field_cell( WP_Post $post, array $field ): void {
		$key   = $field['key'];
		$value = $post->$key ?? '';

		if ( 'textarea' === $field['type'] ) {
			printf(
				'<textarea class="pwbulk-field" data-post-id="%d" data-field-key="%s" data-field-type="post_field" rows="4"%s>%s</textarea>',
				absint( $post->ID ),
				esc_attr( $key ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped in get_character_recommendation_attributes().
				$this->get_character_recommendation_attributes( $field ),
				esc_textarea( (string) $value )
			);
			$this->render_field_input_extras( $post, $field, (string) $value );
			return;
		}

		if ( 'datetime' === $field['type'] ) {
			printf(
				'<input type="datetime-local" class="pwbulk-field" data-post-id="%d" data-field-key="%s" data-field-type="post_field" value="%s">',
				absint( $post->ID ),
				esc_attr( $key ),
				esc_attr( str_replace( ' ', 'T', substr( (string) $value, 0, 16 ) ) )
			);
			return;
		}

		if ( 'select' === $field['type'] ) {
			$this->render_select_cell( $post, $field, $value );
			return;
		}

		// Default: single-line textarea (covers 'text' and any unknown type).
		printf(
			'<textarea class="pwbulk-field pwbulk-field--singleline" data-post-id="%d" data-field-key="%s" data-field-type="post_field" rows="1"%s>%s</textarea>',
			absint( $post->ID ),
			esc_attr( $key ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped in get_character_recommendation_attributes().
			$this->get_character_recommendation_attributes( $field ),
			esc_textarea( (string) $value )
		);
		$this->render_field_input_extras( $post, $field, (string) $value );
	}

	/**
	 * Render a select dropdown cell.
	 *
	 * @param WP_Post         $post       The post.
	 * @param FieldDefinition $field      The field definition.
	 * @param mixed           $value      Current value.
	 * @param string          $field_type The field_type attribute (post_field or meta).
	 * @return void
	 */
	private function render_select_cell( WP_Post $post, array $field, mixed $value, string $field_type = 'post_field' ): void {
		$options = $field['options'] ?? array();

		// For post_author, dynamically build the options list and prepend current authors outside the cap.
		if ( 'post_author' === $field['key'] ) {
			$options           = $this->get_author_options();
			$current_author_id = is_scalar( $value ) ? absint( $value ) : 0;

			if ( $current_author_id > 0 && ! array_key_exists( $current_author_id, $options ) ) {
				$author_label = $this->get_missing_author_label( $current_author_id );
				if ( null !== $author_label ) {
					$options = array( $current_author_id => $author_label ) + $options;
				}
			}
		}

		if ( 'post_status' === $field['key'] ) {
			$post_type_obj = get_post_type_object( $post->post_type );
			$publish_cap   = ( $post_type_obj && isset( $post_type_obj->cap->publish_posts ) ) ? (string) $post_type_obj->cap->publish_posts : 'publish_posts';

			if ( ! current_user_can( $publish_cap ) ) {
				unset( $options['publish'], $options['future'], $options['private'] );
			}

			if ( is_scalar( $value ) || null === $value ) {
				$current_value = (string) $value;

				if ( '' !== $current_value && ! array_key_exists( $current_value, $options ) ) {
					$status_obj = get_post_status_object( $current_value );
					$label      = $status_obj ? $status_obj->label : $current_value;
					$options    = array( $current_value => $label ) + $options;
				}
			}
		}

		printf(
			'<select class="pwbulk-field" data-post-id="%d" data-field-key="%s" data-field-type="%s">',
			absint( $post->ID ),
			esc_attr( $field['key'] ),
			esc_attr( $field_type )
		);

		foreach ( $options as $opt_value => $opt_label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( (string) $opt_value ),
				selected( (string) $value, (string) $opt_value, false ),
				esc_html( $opt_label )
			);
		}

		echo '</select>';
	}

	/**
	 * Render a taxonomy cell.
	 *
	 * @param WP_Post         $post  The post.
	 * @param FieldDefinition $field The field definition.
	 * @return void
	 */
	private function render_taxonomy_cell( WP_Post $post, array $field ): void {
		$taxonomy  = $field['key'];
		$raw_terms = get_the_terms( $post->ID, $taxonomy );
		$terms     = is_array( $raw_terms ) ? $raw_terms : array();

		if ( 'taxonomy_hierarchical' === $field['type'] ) {
			$this->render_hierarchical_taxonomy_cell( $post, $taxonomy, $terms );
		} else {
			$this->render_flat_taxonomy_cell( $post, $taxonomy, $terms );
		}
	}

	/**
	 * Render a hierarchical taxonomy checkbox dropdown.
	 *
	 * @param WP_Post            $post     The post.
	 * @param string             $taxonomy The taxonomy slug.
	 * @param array<int, WP_Term> $terms   Current terms.
	 * @return void
	 */
	private function render_hierarchical_taxonomy_cell( WP_Post $post, string $taxonomy, array $terms ): void {
		$sorted_terms = $this->get_sorted_taxonomy_terms( $taxonomy );
		$current_ids  = wp_list_pluck( $terms, 'term_id' );
		$term_names   = wp_list_pluck( $terms, 'name' );
		$display      = ! empty( $term_names ) ? implode( ', ', $term_names ) : '—';

		?>
		<div class="pwbulk-taxonomy-dropdown" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-field-key="<?php echo esc_attr( $taxonomy ); ?>">
			<button type="button" class="pwbulk-taxonomy-dropdown__trigger" title="<?php echo esc_attr( $display ); ?>" aria-expanded="false">
				<span class="pwbulk-taxonomy-dropdown__label"><?php echo esc_html( $display ); ?></span>
				<span class="dashicons dashicons-arrow-down-alt2"></span>
			</button>
			<div class="pwbulk-taxonomy-dropdown__panel">
		<?php foreach ( $sorted_terms as $entry ) : ?>
			<?php $pad = $entry['depth'] > 0 ? ' style="padding-left: ' . ( $entry['depth'] * 16 ) . 'px"' : ''; ?>
					<label class="pwbulk-taxonomy-dropdown__item"<?php echo $pad; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- computed int * 16, always safe. ?>>
						<input
							type="checkbox"
							value="<?php echo esc_attr( (string) $entry['term']->term_id ); ?>"
			<?php checked( in_array( $entry['term']->term_id, $current_ids, true ) ); ?>
						>
			<?php echo esc_html( $entry['term']->name ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a flat taxonomy (tags) text input.
	 *
	 * @param WP_Post            $post     The post.
	 * @param string             $taxonomy The taxonomy slug.
	 * @param array<int, WP_Term> $terms   Current terms.
	 * @return void
	 */
	private function render_flat_taxonomy_cell( WP_Post $post, string $taxonomy, array $terms ): void {
		$term_names = wp_list_pluck( $terms, 'name' );
		$value      = implode( ', ', $term_names );

		printf(
			'<textarea class="pwbulk-field pwbulk-field--singleline pwbulk-field--tags" data-post-id="%d" data-field-key="%s" data-field-type="taxonomy" rows="1" placeholder="%s">%s</textarea>',
			absint( $post->ID ),
			esc_attr( $taxonomy ),
			esc_attr__( 'Comma-separated terms', 'presswow-bulkedit' ),
			esc_textarea( $value )
		);
	}

	/**
	 * Render a multi-value meta field with partial-update controls.
	 *
	 * @param WP_Post              $post  The post.
	 * @param array<string, mixed> $field The field definition.
	 * @param mixed                $value Current meta value.
	 * @return void
	 */
	private function render_multi_select_meta_cell( WP_Post $post, array $field, mixed $value ): void {
		$options    = is_array( $field['options'] ?? null ) ? $field['options'] : array();
		$operations = $this->get_multi_select_operations( $field );
		$current    = $this->normalize_multi_select_values( $value );
		$display    = $this->get_multi_select_display_label( $current, $options, $field );

		?>
		<div
			class="pwbulk-multi-select"
			data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>"
			data-field-key="<?php echo esc_attr( $field['key'] ); ?>"
			data-field-type="meta"
			data-empty-label="<?php echo esc_attr( $field['empty_label'] ?? '—' ); ?>"
		>
			<button type="button" class="pwbulk-multi-select__trigger" title="<?php echo esc_attr( $display ); ?>" aria-expanded="false">
				<span class="pwbulk-multi-select__label"><?php echo esc_html( $display ); ?></span>
				<span class="dashicons dashicons-arrow-down-alt2"></span>
			</button>
			<div class="pwbulk-multi-select__panel">
		<?php if ( count( $operations ) > 1 ) : ?>
					<div class="pwbulk-multi-select__operations">
						<label class="pwbulk-multi-select__operations-label" for="pwbulk-operation-<?php echo esc_attr( (string) $post->ID . '-' . $field['key'] ); ?>">
			<?php esc_html_e( 'Operation', 'presswow-bulkedit' ); ?>
						</label>
						<select
							id="pwbulk-operation-<?php echo esc_attr( (string) $post->ID . '-' . $field['key'] ); ?>"
							class="pwbulk-multi-select__operation"
						>
			<?php foreach ( $operations as $operation ) : ?>
								<option value="<?php echo esc_attr( $operation ); ?>" <?php selected( 'set', $operation ); ?>>
				<?php echo esc_html( $this->get_multi_select_operation_label( $operation ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>

		<?php foreach ( $options as $option_value => $option_label ) : ?>
					<label class="pwbulk-multi-select__item">
						<input
							type="checkbox"
							value="<?php echo esc_attr( (string) $option_value ); ?>"
			<?php checked( in_array( (string) $option_value, $current, true ) ); ?>
						>
			<?php echo esc_html( $option_label ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php

		do_action( 'pwbulk_after_field_input', $post, $field );
	}

	/**
	 * Render a meta field cell.
	 *
	 * @param WP_Post         $post  The post.
	 * @param FieldDefinition $field The field definition.
	 * @return void
	 */
	private function render_meta_cell( WP_Post $post, array $field ): void {
		$value = get_post_meta( $post->ID, $field['key'], true );

		if ( 'multi_select' === $field['type'] ) {
			$this->render_multi_select_meta_cell( $post, $field, $value );
			return;
		}

		if ( 'textarea' === $field['type'] ) {
			printf(
				'<textarea class="pwbulk-field" data-post-id="%d" data-field-key="%s" data-field-type="meta" rows="4"%s>%s</textarea>',
				absint( $post->ID ),
				esc_attr( $field['key'] ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped in get_character_recommendation_attributes().
				$this->get_character_recommendation_attributes( $field ),
				esc_textarea( (string) $value )
			);
			$this->render_field_input_extras( $post, $field, (string) $value );
			return;
		}

		if ( 'checkbox' === $field['type'] ) {
			printf(
				'<input type="checkbox" class="pwbulk-field" data-post-id="%d" data-field-key="%s" data-field-type="meta" %s value="1">',
				absint( $post->ID ),
				esc_attr( $field['key'] ),
				checked( (bool) $value, true, false )
			);
			return;
		}

		if ( 'select' === $field['type'] ) {
			$this->render_select_cell( $post, $field, $value, 'meta' );
			return;
		}

		// Map field type to HTML input type. Most types share the same input pattern.
		$input_type = match ( $field['type'] ) {
			'datetime' => 'datetime-local',
			'number', 'date', 'time', 'url', 'email' => $field['type'],
			default    => 'text',
		};

		// For text-type meta fields, use a single-line textarea.
		if ( 'text' === $input_type ) {
			printf(
				'<textarea class="pwbulk-field pwbulk-field--singleline" data-post-id="%d" data-field-key="%s" data-field-type="meta" rows="1"%s>%s</textarea>',
				absint( $post->ID ),
				esc_attr( $field['key'] ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped in get_character_recommendation_attributes().
				$this->get_character_recommendation_attributes( $field ),
				esc_textarea( (string) $value )
			);
			$this->render_field_input_extras( $post, $field, (string) $value );
			return;
		}

		printf(
			'<input type="%s" class="pwbulk-field" data-post-id="%d" data-field-key="%s" data-field-type="meta" value="%s"%s>',
			esc_attr( $input_type ),
			absint( $post->ID ),
			esc_attr( $field['key'] ),
			esc_attr( (string) $value ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped in get_character_recommendation_attributes().
			$this->get_character_recommendation_attributes( $field )
		);
		$this->render_field_input_extras( $post, $field, (string) $value );
	}

	/**
	 * Normalize a stored meta value to a unique string array.
	 *
	 * @param mixed $value Raw stored meta value.
	 * @return array<int, string>
	 */
	private function normalize_multi_select_values( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) && null !== $item ) {
				continue;
			}

			$sanitized = sanitize_text_field( (string) $item );

			if ( '' === $sanitized || in_array( $sanitized, $normalized, true ) ) {
				continue;
			}

			$normalized[] = $sanitized;
		}

		return $normalized;
	}

	/**
	 * Get the allowed operations for a multi-select field.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array<int, string>
	 */
	private function get_multi_select_operations( array $field ): array {
		$operations = array();

		if ( is_array( $field['operations'] ?? null ) ) {
			foreach ( $field['operations'] as $operation ) {
				if ( ! is_scalar( $operation ) && null !== $operation ) {
					continue;
				}

				$normalized = sanitize_key( (string) $operation );

				if ( in_array( $normalized, array( 'set', 'add', 'remove' ), true ) && ! in_array( $normalized, $operations, true ) ) {
					$operations[] = $normalized;
				}
			}
		}

		if ( empty( $operations ) ) {
			$operations[] = 'set';
		}

		return $operations;
	}

	/**
	 * Get the human label for a multi-select operation.
	 *
	 * @param string $operation Operation key.
	 * @return string
	 */
	private function get_multi_select_operation_label( string $operation ): string {
		return match ( $operation ) {
			'add'    => __( 'Add these values', 'presswow-bulkedit' ),
			'remove' => __( 'Remove these values', 'presswow-bulkedit' ),
			default  => __( 'Set exactly these values', 'presswow-bulkedit' ),
		};
	}

	/**
	 * Build the trigger label for a multi-select field.
	 *
	 * @param array<int, string>   $values  Selected stored values.
	 * @param array<string, mixed> $options Available option labels keyed by value.
	 * @param array<string, mixed> $field   Field definition.
	 * @return string
	 */
	private function get_multi_select_display_label( array $values, array $options, array $field ): string {
		if ( empty( $values ) ) {
			return is_scalar( $field['empty_label'] ?? null ) && '' !== (string) $field['empty_label']
			? (string) $field['empty_label']
			: '—';
		}

		$labels = array();

		foreach ( $values as $value ) {
			$labels[] = isset( $options[ $value ] ) && is_scalar( $options[ $value ] )
			? (string) $options[ $value ]
			: $value;
		}

		return implode( ', ', $labels );
	}

	/**
	 * Render informational UI immediately after a field input.
	 *
	 * @param WP_Post         $post  Current post.
	 * @param FieldDefinition $field Field definition.
	 * @param string          $value Current field value.
	 * @return void
	 */
	private function render_field_input_extras( WP_Post $post, array $field, string $value ): void {
		$recommendations = $this->get_character_recommendation_config( $field );

		ob_start();
		do_action( 'pwbulk_after_field_input', $post, $field );
		$action_markup = trim( (string) ob_get_clean() );

		if ( null === $recommendations && '' === $action_markup ) {
			return;
		}

		echo '<div class="pwbulk-field__extras">';

		if ( null !== $recommendations ) {
			$this->render_character_recommendation( $recommendations, $value );
		}

		if ( '' !== $action_markup ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hook callbacks are responsible for escaping their own markup.
			echo $action_markup;
		}

		echo '</div>';
	}

	/**
	 * Render the character recommendation indicator.
	 *
	 * @param array<string, mixed> $recommendations Normalized recommendation config.
	 * @param string               $value           Current field value.
	 * @return void
	 */
	private function render_character_recommendation( array $recommendations, string $value ): void {
		$current_count = mb_strlen( $value );
		$bucket        = $this->get_character_recommendation_bucket( $current_count, $recommendations );
		$classes       = 'pwbulk-character-recommendation';

		if ( null !== $bucket ) {
			$classes .= ' pwbulk-character-recommendation--' . $bucket;
		}

		printf(
			'<span class="%1$s" aria-live="polite"><span class="pwbulk-character-recommendation__current">%2$d</span>/<span class="pwbulk-character-recommendation__optimal">%3$s</span></span>',
			esc_attr( $classes ),
			absint( $current_count ),
			esc_html( (string) $recommendations['optimalLabel'] )
		);
	}

	/**
	 * Build the HTML data attributes for character recommendations.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	private function get_character_recommendation_attributes( array $field ): string {
		$cache_key = $this->get_field_cache_key( $field );

		if ( null !== $cache_key && array_key_exists( $cache_key, $this->character_recommendation_attr_cache ) ) {
			return $this->character_recommendation_attr_cache[ $cache_key ];
		}

		$recommendations = $this->get_character_recommendation_config( $field );

		if ( null === $recommendations ) {
			if ( null !== $cache_key ) {
				$this->character_recommendation_attr_cache[ $cache_key ] = '';
			}

			return '';
		}

		$json = wp_json_encode(
			$recommendations,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		$attr = false !== $json
		? sprintf( ' data-character-recommendations="%s"', esc_attr( $json ) )
		: '';

		if ( null !== $cache_key ) {
			$this->character_recommendation_attr_cache[ $cache_key ] = $attr;
		}

		return $attr;
	}

	/**
	 * Resolve a memoization cache key for a field definition.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return string|null
	 */
	private function get_field_cache_key( array $field ): ?string {
		$field_type = $field['field_type'] ?? null;
		$key        = $field['key'] ?? null;

		if ( ! is_string( $field_type ) || ! is_string( $key ) || '' === $key ) {
			return null;
		}

		return $field_type . ':' . $key;
	}

	/**
	 * Get the memoized character recommendation config for a field.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array<string, mixed>|null
	 */
	private function get_character_recommendation_config( array $field ): ?array {
		$cache_key = $this->get_field_cache_key( $field );

		if ( null !== $cache_key && array_key_exists( $cache_key, $this->character_recommendation_config_cache ) ) {
			return $this->character_recommendation_config_cache[ $cache_key ];
		}

		$resolved = $this->build_character_recommendation_config( $field );

		if ( null !== $cache_key ) {
			$this->character_recommendation_config_cache[ $cache_key ] = $resolved;
		}

		return $resolved;
	}

	/**
	 * Normalize the optional character recommendation config for a field.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array<string, mixed>|null
	 */
	private function build_character_recommendation_config( array $field ): ?array {
		if ( ! $this->supports_character_recommendations( $field ) ) {
			return null;
		}

		$raw_recommendations = $field['character_recommendations'] ?? null;

		if ( ! is_array( $raw_recommendations ) || ! is_array( $raw_recommendations['buckets'] ?? null ) ) {
			return null;
		}

		$buckets = array();

		foreach ( $raw_recommendations['buckets'] as $bucket => $rules ) {
			$normalized_bucket = sanitize_key( (string) $bucket );

			if ( ! in_array( $normalized_bucket, self::CHARACTER_RECOMMENDATION_BUCKETS, true ) || ! is_array( $rules ) ) {
				continue;
			}

			$normalized_rules = array();

			foreach ( $rules as $rule ) {
				$normalized_rule = $this->normalize_character_recommendation_rule( $rule );

				if ( null !== $normalized_rule ) {
					$normalized_rules[] = $normalized_rule;
				}
			}

			if ( ! empty( $normalized_rules ) ) {
				$buckets[ $normalized_bucket ] = $normalized_rules;
			}
		}

		if ( empty( $buckets ) ) {
			return null;
		}

		$optimal_label = $this->get_character_recommendation_optimal_label( $raw_recommendations, $buckets );

		if ( '' === $optimal_label ) {
			return null;
		}

		return array(
			'optimalLabel' => $optimal_label,
			'buckets'      => $buckets,
		);
	}

	/**
	 * Determine whether a field type can render character recommendations.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return bool
	 */
	private function supports_character_recommendations( array $field ): bool {
		$type = sanitize_key( (string) ( $field['type'] ?? '' ) );

		return in_array( $type, array( 'text', 'textarea', 'url', 'email' ), true );
	}

	/**
	 * Normalize a recommendation rule.
	 *
	 * @param mixed $rule Raw rule configuration.
	 * @return array<string, int|string>|null
	 */
	private function normalize_character_recommendation_rule( mixed $rule ): ?array {
		if ( ! is_array( $rule ) ) {
			return null;
		}

		$operator = is_scalar( $rule['operator'] ?? null ) ? sanitize_key( (string) $rule['operator'] ) : '';
		$value    = $this->normalize_character_recommendation_number( $rule['value'] ?? null );
		$min      = $this->normalize_character_recommendation_number( $rule['min'] ?? null );
		$max      = $this->normalize_character_recommendation_number( $rule['max'] ?? null );

		if ( '' === $operator ) {
			if ( null !== $min && null !== $max ) {
				$operator = 'between';
			} elseif ( null !== $min ) {
				$operator = 'gte';
			} elseif ( null !== $max ) {
				$operator = 'lte';
			} elseif ( null !== $value ) {
				$operator = 'eq';
			}
		}

		if ( null === $value ) {
			if ( in_array( $operator, array( 'gt', 'gte' ), true ) ) {
				$value = $min;
			} elseif ( in_array( $operator, array( 'lt', 'lte' ), true ) ) {
				$value = $max;
			}
		}

		return match ( $operator ) {
			'lt', 'lte', 'gt', 'gte', 'eq' => null !== $value
			? array(
				'operator' => $operator,
				'value'    => $value,
			)
			: null,
			'between' => null !== $min && null !== $max
			? array(
				'operator' => 'between',
				'min'      => min( $min, $max ),
				'max'      => max( $min, $max ),
			)
			: null,
			default   => null,
		};
	}

	/**
	 * Normalize a numeric comparison boundary.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	private function normalize_character_recommendation_number( mixed $value ): ?int {
		if ( ! is_scalar( $value ) && null !== $value ) {
			return null;
		}

		if ( null === $value || '' === (string) $value || ! is_numeric( (string) $value ) ) {
			return null;
		}

		return max( 0, (int) $value );
	}

	/**
	 * Resolve the optimal-count label.
	 *
	 * @param array<string, mixed>                                   $raw_recommendations Raw config.
	 * @param array<string, array<int, CharacterRecommendationRule>> $buckets             Normalized buckets.
	 * @return string
	 */
	private function get_character_recommendation_optimal_label( array $raw_recommendations, array $buckets ): string {
		$optimal = $raw_recommendations['optimal'] ?? null;

		if ( is_scalar( $optimal ) && '' !== trim( (string) $optimal ) ) {
			return sanitize_text_field( (string) $optimal );
		}

		if ( is_array( $optimal ) && is_scalar( $optimal['label'] ?? null ) && '' !== trim( (string) $optimal['label'] ) ) {
			return sanitize_text_field( (string) $optimal['label'] );
		}

		if ( ! empty( $buckets['green'][0] ) ) {
			return $this->format_character_recommendation_label( $buckets['green'][0] );
		}

		return '';
	}

	/**
	 * Format a rule as a readable label.
	 *
	 * @param array<string, int|string> $rule Normalized rule.
	 * @return string
	 */
	private function format_character_recommendation_label( array $rule ): string {
		return match ( $rule['operator'] ?? '' ) {
			'between' => sprintf( '%d-%d', (int) $rule['min'], (int) $rule['max'] ),
			'gt'      => sprintf( '%d+', ( (int) $rule['value'] ) + 1 ),
			'gte'     => sprintf( '%d+', (int) $rule['value'] ),
			'lt'      => sprintf( '<%d', (int) $rule['value'] ),
			'lte'     => sprintf( '<=%d', (int) $rule['value'] ),
			'eq'      => (string) (int) $rule['value'],
			default   => '',
		};
	}

	/**
	 * Determine the active recommendation bucket for a character count.
	 *
	 * @param int                  $count           Current character count.
	 * @param array<string, mixed> $recommendations Normalized config.
	 * @return string|null
	 */
	private function get_character_recommendation_bucket( int $count, array $recommendations ): ?string {
		foreach ( $recommendations['buckets'] as $bucket => $rules ) {
			if ( ! is_array( $rules ) ) {
				continue;
			}

			foreach ( $rules as $rule ) {
				if ( is_array( $rule ) && $this->matches_character_recommendation_rule( $count, $rule ) ) {
					return (string) $bucket;
				}
			}
		}

		return null;
	}

	/**
	 * Check whether a character count matches a recommendation rule.
	 *
	 * @param int                       $count Current character count.
	 * @param array<string, int|string> $rule  Normalized rule.
	 * @return bool
	 */
	private function matches_character_recommendation_rule( int $count, array $rule ): bool {
		return match ( $rule['operator'] ?? '' ) {
			'lt'      => $count < (int) $rule['value'],
			'lte'     => $count <= (int) $rule['value'],
			'gt'      => $count > (int) $rule['value'],
			'gte'     => $count >= (int) $rule['value'],
			'eq'      => $count === (int) $rule['value'],
			'between' => $count >= (int) $rule['min'] && $count <= (int) $rule['max'],
			default   => false,
		};
	}

	/**
	 * Render pagination controls.
	 *
	 * @param int                                      $total_posts Total number of posts.
	 * @param int                                      $total_pages Total number of pages.
	 * @param int                                      $paged       Current page.
	 * @param int                                      $per_page    Posts per page.
	 * @param array<string, string|array<int, string>> $base_params Preserved query parameters for pagination links.
	 * @return void
	 */
	private function render_pagination( int $total_posts, int $total_pages, int $paged, int $per_page, array $base_params ): void {
		if ( $total_pages <= 1 ) {
			?>
			<div class="pwbulk-pagination">
				<span class="pwbulk-pagination__info">
			<?php
			/* translators: %d: Total number of posts */
			printf( esc_html__( '%d posts', 'presswow-bulkedit' ), absint( $total_posts ) );
			?>
				</span>
			</div>
			<?php
			return;
		}

		$start = ( ( $paged - 1 ) * $per_page ) + 1;
		$end   = min( $paged * $per_page, $total_posts );

		?>
		<div class="pwbulk-pagination">
			<span class="pwbulk-pagination__info">
		<?php
		printf(
					/* translators: 1: Start number, 2: End number, 3: Total number */
			esc_html__( 'Showing %1$d–%2$d of %3$d posts', 'presswow-bulkedit' ),
			absint( $start ),
			absint( $end ),
			absint( $total_posts )
		);
		?>
			</span>
			<span class="pwbulk-pagination__links">
		<?php if ( $paged > 1 ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array_merge( $base_params, array( 'paged' => $paged - 1 ) ), admin_url( 'tools.php' ) ) ); ?>" class="pwbulk-pagination__link">&laquo; <?php esc_html_e( 'Prev', 'presswow-bulkedit' ); ?></a>
				<?php endif; ?>

		<?php
		// Truncated pagination: 1 ... [current-2 .. current+2] ... last.
		$page_links  = array( 1 );
		$range_start = max( 2, $paged - 2 );
		$range_end   = min( $total_pages - 1, $paged + 2 );

		if ( $range_start > 2 ) {
			$page_links[] = '...';
		}
		for ( $i = $range_start; $i <= $range_end; $i++ ) {
			$page_links[] = $i;
		}
		if ( $range_end < $total_pages - 1 ) {
			$page_links[] = '...';
		}
		$page_links[] = $total_pages;

		foreach ( $page_links as $page_link ) :
			if ( '...' === $page_link ) :
				?>
						<span class="pwbulk-pagination__ellipsis">&hellip;</span>
					<?php elseif ( $page_link === $paged ) : ?>
						<span class="pwbulk-pagination__current"><?php echo esc_html( (string) $page_link ); ?></span>
					<?php else : ?>
						<a href="<?php echo esc_url( add_query_arg( array_merge( $base_params, array( 'paged' => $page_link ) ), admin_url( 'tools.php' ) ) ); ?>" class="pwbulk-pagination__link"><?php echo esc_html( (string) $page_link ); ?></a>
						<?php
					endif;
				endforeach;
		?>

		<?php if ( $paged < $total_pages ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array_merge( $base_params, array( 'paged' => $paged + 1 ) ), admin_url( 'tools.php' ) ) ); ?>" class="pwbulk-pagination__link"><?php esc_html_e( 'Next', 'presswow-bulkedit' ); ?> &raquo;</a>
				<?php endif; ?>
			</span>
		</div>
		<?php
	}

	/**
	 * Get author options for the author dropdown.
	 *
	 * @return array<int, string> User ID => display name.
	 */
	private function get_author_options(): array {
		if ( null !== $this->author_cache ) {
			return $this->author_cache;
		}

		$users   = get_users(
			array(
				'capability' => array( 'edit_posts' ),
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
				'orderby'    => 'display_name',
				'order'      => 'ASC',
			)
		);
		$options = array();

		foreach ( $users as $user ) {
			if ( ! is_object( $user ) || ! isset( $user->ID, $user->display_name ) ) {
				continue;
			}

			$user_id = (int) $user->ID;
			if ( $user_id > 0 ) {
				$options[ $user_id ] = (string) $user->display_name;
			}
		}

		$this->author_cache = $options;

		return $options;
	}

	/**
	 * Resolve a display label for a post author omitted by the bounded user query.
	 *
	 * @param int $author_id Post author user ID.
	 * @return string|null
	 */
	private function get_missing_author_label( int $author_id ): ?string {
		if ( array_key_exists( $author_id, $this->missing_author_cache ) ) {
			return $this->missing_author_cache[ $author_id ];
		}

		$user  = get_userdata( $author_id );
		$label = null;

		if ( $user instanceof WP_User ) {
			$label = '' !== $user->display_name ? $user->display_name : $user->user_login;
		}

		$this->missing_author_cache[ $author_id ] = $label;

		return $label;
	}
}
