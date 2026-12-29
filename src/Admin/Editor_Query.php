<?php
/**
 * Query and filter-option data access for the bulk editor.
 *
 * @package PressWOW\BulkEdit\Admin
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Admin;

use PressWOW\BulkEdit\Services\Language_Source;
use PressWOW\BulkEdit\Services\Neutral_Language_Source;
use WP_Post;
use WP_Query;

final class Editor_Query {

	/** @var array<int, string> */
	public const FILTERABLE_POST_STATUSES = array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' );

	private const PARENT_OPTIONS_BATCH_SIZE = 100;

	private Language_Source $language_source;

	/** @var array<string, string>|null */
	private ?array $languages_cache = null;

	public function __construct( ?Language_Source $language_source = null ) {
		$this->language_source = $language_source ?? new Neutral_Language_Source();
	}

	/** @return array<string, string> */
	public function get_languages(): array {
		return $this->languages_cache ??= $this->language_source->get_languages();
	}

	/** @return array<int, array{year: int, month: int}> */
	public function get_available_months( string $post_type ): array {
		global $wpdb;

		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT YEAR( post_date ) AS year, MONTH( post_date ) AS month FROM {$wpdb->posts} WHERE post_type = %s AND post_status != 'auto-draft' AND post_date != '0000-00-00 00:00:00' ORDER BY year DESC, month DESC",
				$post_type
			)
		);
		$months = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_object( $row ) && isset( $row->year, $row->month ) && (int) $row->year > 0 && (int) $row->month >= 1 && (int) $row->month <= 12 ) {
				$months[] = array(
					'year'  => (int) $row->year,
					'month' => (int) $row->month,
				);
			}
		}
		return $months;
	}

	/**
	 * Selectable parent posts for a hierarchical post type (intentionally not author-scoped).
	 *
	 * @return array<int, string> Post ID => title.
	 */
	public function get_parent_options( string $post_type, int $batch_size = self::PARENT_OPTIONS_BATCH_SIZE ): array {
		global $wpdb;

		$raw_ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = %s AND post_parent > 0 AND post_status NOT IN ( 'auto-draft', 'trash' )",
				$post_type
			)
		);
		$parent_ids = array_values( array_filter( array_map( 'absint', (array) $raw_ids ) ) );
		if ( empty( $parent_ids ) ) {
			return array();
		}

		$batch_size = max( 1, $batch_size );
		$max_pages  = (int) ceil( count( $parent_ids ) / $batch_size );
		$paged      = 1;
		$options    = array();

		do {
			$query       = new WP_Query(
				array(
					'post_type'              => $post_type,
					'post__in'               => $parent_ids,
					'posts_per_page'         => $batch_size,
					'paged'                  => $paged,
					'post_status'            => 'any',
					'orderby'                => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'suppress_filters'       => false,
				)
			);
			$batch_count = count( $query->posts );
			foreach ( $query->posts as $parent_post ) {
				if ( $parent_post instanceof WP_Post ) {
					/* translators: %d: Post ID */
					$options[ $parent_post->ID ] = '' !== $parent_post->post_title ? $parent_post->post_title : sprintf( __( '(no title) #%d', 'presswow-bulkedit' ), $parent_post->ID );
				}
			}
			++$paged;
		} while ( $batch_count === $batch_size && $paged <= $max_pages );

		return $options;
	}

	/** @param array<int, int> $post_ids Specific post IDs (from bulk action). */
	public function query_posts( string $post_type, array $post_ids, string $month, string $status, string $taxonomy, string $term, string $language, string $parent_filter, int $paged, int $per_page, bool $needs_meta = true, bool $needs_terms = true ): WP_Query {
		$args = array(
			'post_type'              => $post_type,
			'posts_per_page'         => $per_page,
			'paged'                  => $paged,
			'post_status'            => '' !== $status ? $status : ( 'attachment' === $post_type ? 'inherit' : self::FILTERABLE_POST_STATUSES ),
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => $needs_meta,
			'update_post_term_cache' => $needs_terms,
		);

		if ( ! empty( $post_ids ) ) {
			$args['post__in'] = $post_ids;
			$args['orderby']  = 'post__in';
		}
		if ( 6 === strlen( $month ) ) {
			$args['year']     = (int) substr( $month, 0, 4 );
			$args['monthnum'] = (int) substr( $month, 4, 2 );
		}
		if ( '' !== $taxonomy && '' !== $term && taxonomy_exists( $taxonomy ) ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $term,
				),
			);
		}
		if ( is_post_type_hierarchical( $post_type ) ) {
			if ( 'top' === $parent_filter ) {
				$args['post_parent'] = 0;
			} elseif ( '' !== $parent_filter && ctype_digit( $parent_filter ) ) {
				$parent_id               = (int) $parent_filter;
				$translated_ids          = ! empty( $this->get_languages() ) ? $this->language_source->get_post_translation_ids( $parent_id ) : array();
				$args['post_parent__in'] = ! empty( $translated_ids ) ? array_values( $translated_ids ) : array( $parent_id );
			}
		}

		$post_type_obj = get_post_type_object( $post_type );
		if ( $post_type_obj && ! current_user_can( $post_type_obj->cap->edit_others_posts ) ) {
			$args['author'] = get_current_user_id();
		}
		return $this->language_source->query_posts( $args, ! empty( $this->get_languages() ) ? $language : '' );
	}
}
