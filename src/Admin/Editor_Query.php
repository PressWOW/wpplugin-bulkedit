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

/**
 * Queries posts and filter dropdown datasets for the bulk editor screen.
 */
final class Editor_Query {

	/**
	 * Post statuses exposed in the v1 status filter.
	 *
	 * @var array<int, string>
	 */
	public const FILTERABLE_POST_STATUSES = array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' );

	/**
	 * Batch size used when loading parent dropdown options.
	 */
	private const PARENT_OPTIONS_BATCH_SIZE = 100;

	/**
	 * Multilingual language source.
	 *
	 * @var Language_Source
	 */
	private Language_Source $language_source;

	/**
	 * Cached language list (slug => name).
	 *
	 * @var array<string, string>|null
	 */
	private ?array $languages_cache = null;

	/**
	 * Constructor.
	 *
	 * @param Language_Source|null $language_source Optional provider-neutral language source.
	 */
	public function __construct( ?Language_Source $language_source = null ) {
		$this->language_source = $language_source ?? new Neutral_Language_Source();
	}

	/**
	 * Get the available languages, cached for the request.
	 *
	 * @return array<string, string> Slug => display name.
	 */
	public function get_languages(): array {
		if ( null === $this->languages_cache ) {
			$this->languages_cache = $this->language_source->get_languages();
		}

		return $this->languages_cache;
	}

	/**
	 * Get distinct publication year/month pairs for a post type.
	 *
	 * @param string $post_type The post type slug.
	 * @return array<int, array{year: int, month: int}>
	 */
	public function get_available_months( string $post_type ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT YEAR( post_date ) AS year, MONTH( post_date ) AS month
				FROM {$wpdb->posts}
				WHERE post_type = %s
					AND post_status != 'auto-draft'
					AND post_date != '0000-00-00 00:00:00'
				ORDER BY year DESC, month DESC",
				$post_type
			)
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$months = array();

		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->year, $row->month ) ) {
				continue;
			}

			$year  = (int) $row->year;
			$month = (int) $row->month;

			if ( $year <= 0 || $month < 1 || $month > 12 ) {
				continue;
			}

			$months[] = array(
				'year'  => $year,
				'month' => $month,
			);
		}

		return $months;
	}

	/**
	 * Get the selectable parent posts for a hierarchical post type.
	 *
	 * Only posts that are actually the parent of at least one non-trashed post
	 * are returned, ordered by menu order then title. The list is intentionally
	 * not author-scoped: a parent owned by another user can still scope a
	 * filter for posts the current user can edit.
	 *
	 * @param string $post_type  The post type slug.
	 * @param int    $batch_size Maximum parent records loaded per WP_Query page.
	 * @return array<int, string> Post ID => title.
	 */
	public function get_parent_options( string $post_type, int $batch_size = self::PARENT_OPTIONS_BATCH_SIZE ): array {
		global $wpdb;

		// Distinct parents referenced by non-trashed children of this post type.
		$parent_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_parent FROM {$wpdb->posts}
				WHERE post_type = %s AND post_parent > 0 AND post_status NOT IN ( 'auto-draft', 'trash' )",
				$post_type
			)
		);

		$parent_ids = array_values( array_filter( array_map( 'absint', (array) $parent_ids ) ) );

		if ( empty( $parent_ids ) ) {
			return array();
		}

		$batch_size = max( 1, $batch_size );
		$max_pages  = (int) ceil( count( $parent_ids ) / $batch_size );
		$paged      = 1;
		$options    = array();

		do {
			$query = new WP_Query(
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
				if ( ! $parent_post instanceof WP_Post ) {
					continue;
				}

				$title = $parent_post->post_title;
				if ( '' === $title ) {
					/* translators: %d: Post ID */
					$title = sprintf( __( '(no title) #%d', 'presswow-bulkedit' ), $parent_post->ID );
				}

				$options[ $parent_post->ID ] = $title;
			}

			++$paged;
		} while ( $batch_count === $batch_size && $paged <= $max_pages );

		return $options;
	}

	/**
	 * Query posts based on filters.
	 *
	 * @param string          $post_type     The post type.
	 * @param array<int, int> $post_ids      Specific post IDs (from bulk action).
	 * @param string          $month         Month filter (YYYYMM).
	 * @param string          $status        Post status filter.
	 * @param string          $taxonomy      Taxonomy filter.
	 * @param string          $term          Term filter.
	 * @param string          $language      Language filter ("" = admin default, "all" = every language, or a slug).
	 * @param string          $parent_filter Parent filter ("" = all, "top" = top-level only, or a post ID).
	 * @param int             $paged         Current page.
	 * @param int             $per_page      Posts per page.
	 * @return WP_Query
	 */
	public function query_posts( string $post_type, array $post_ids, string $month, string $status, string $taxonomy, string $term, string $language, string $parent_filter, int $paged, int $per_page ): WP_Query {
		$args = array(
			'post_type'      => $post_type,
			'posts_per_page' => $per_page,
			'paged'          => $paged,
			'post_status'    => $this->get_query_post_status( $post_type, $status ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		// Specific post IDs from bulk action.
		if ( ! empty( $post_ids ) ) {
			$args['post__in'] = $post_ids;
			$args['orderby']  = 'post__in';
		}

		// Month filter.
		if ( ! empty( $month ) && 6 === strlen( $month ) ) {
			$args['year']     = (int) substr( $month, 0, 4 );
			$args['monthnum'] = (int) substr( $month, 4, 2 );
		}

		// Taxonomy filter.
		if ( ! empty( $taxonomy ) && ! empty( $term ) && taxonomy_exists( $taxonomy ) ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $term,
				),
			);
		}

		// Parent filter (hierarchical post types only). A specific parent is
		// expanded to its whole translation group so the filter still matches when
		// combined with a language filter — each language has its own parent post.
		if ( is_post_type_hierarchical( $post_type ) ) {
			if ( 'top' === $parent_filter ) {
				$args['post_parent'] = 0;
			} elseif ( '' !== $parent_filter && ctype_digit( $parent_filter ) ) {
				$args['post_parent__in'] = $this->get_parent_filter_ids( (int) $parent_filter );
			}
		}

		// Respect user capabilities — only show posts the user can edit.
		$post_type_obj = get_post_type_object( $post_type );
		if ( $post_type_obj && ! current_user_can( $post_type_obj->cap->edit_others_posts ) ) {
			$args['author'] = get_current_user_id();
		}

		return $this->language_source->query_posts( $args, ! empty( $this->get_languages() ) ? $language : '' );
	}

	/**
	 * Resolve the parent filter to every post ID in its translation group.
	 *
	 * In a multilingual setup each language has its own parent post, so a parent
	 * chosen in one language must also match its translated parents. Without a
	 * multilingual plugin configured this is just the selected ID.
	 *
	 * @param int $parent_id Selected parent post ID.
	 * @return array<int, int> Parent IDs to match (always non-empty).
	 */
	private function get_parent_filter_ids( int $parent_id ): array {
		if ( empty( $this->get_languages() ) ) {
			return array( $parent_id );
		}

		$ids = $this->language_source->get_post_translation_ids( $parent_id );

		return ! empty( $ids ) ? array_values( $ids ) : array( $parent_id );
	}

	/**
	 * Get the WP_Query post_status value from the selected filter.
	 *
	 * @param string $post_type Current post type.
	 * @param string $status    Selected status filter.
	 * @return string|array<int, string>
	 */
	private function get_query_post_status( string $post_type, string $status ): string|array {
		if ( ! empty( $status ) ) {
			return $status;
		}

		if ( 'attachment' === $post_type ) {
			return 'inherit';
		}

		return self::FILTERABLE_POST_STATUSES;
	}
}
