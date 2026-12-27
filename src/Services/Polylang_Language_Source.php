<?php
/**
 * Polylang-backed language source.
 *
 * Wraps the public Polylang API (`pll_languages_list`) behind the
 * {@see Language_Source} contract. This is the only class in the plugin that
 * references Polylang, keeping the integration loose-coupled and optional.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Query;

/**
 * Reads the configured site languages from Polylang when it is active.
 */
final class Polylang_Language_Source implements Language_Source {

	/**
	 * Get the configured Polylang languages as slug => name.
	 *
	 * Returns an empty array when Polylang is not active or no languages are
	 * configured, which disables the language filter entirely.
	 *
	 * @return array<string, string>
	 */
	public function get_languages(): array {
		if ( ! self::is_available() ) {
			return array();
		}

		$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
		$names = pll_languages_list( array( 'fields' => 'name' ) );

		if ( ! is_array( $slugs ) || empty( $slugs ) ) {
			return array();
		}

		// Fall back to slugs as labels if Polylang returns a mismatched name list.
		if ( ! is_array( $names ) || count( $names ) !== count( $slugs ) ) {
			$names = $slugs;
		}

		$slugs     = array_values( $slugs );
		$names     = array_values( $names );
		$languages = array();

		foreach ( $slugs as $index => $slug ) {
			if ( ! is_scalar( $slug ) ) {
				continue;
			}

			$slug = sanitize_key( (string) $slug );

			if ( '' === $slug || isset( $languages[ $slug ] ) ) {
				continue;
			}

			$name = isset( $names[ $index ] ) && is_scalar( $names[ $index ] ) ? (string) $names[ $index ] : '';
			$name = sanitize_text_field( $name );

			$languages[ $slug ] = '' !== $name ? $name : $slug;
		}

		return $languages;
	}

	/**
	 * Get every post ID in the given post's Polylang translation group.
	 *
	 * Uses Polylang's public `pll_get_post_translations()` to map a post to its
	 * translations in every language. Returns just the given ID when Polylang is
	 * inactive or the post has no recorded translations.
	 *
	 * @param int $post_id Post ID to expand into its translation group.
	 * @return array<int, int> List of post IDs including the original.
	 */
	public function get_post_translation_ids( int $post_id ): array {
		if ( $post_id <= 0 ) {
			return array();
		}

		if ( ! $this->is_pll_get_post_translations_active() ) {
			return array( $post_id );
		}

		$translations = pll_get_post_translations( $post_id );

		if ( ! is_array( $translations ) || empty( $translations ) ) {
			return array( $post_id );
		}

		$ids = array_values( array_filter( array_map( 'absint', $translations ) ) );

		if ( ! in_array( $post_id, $ids, true ) ) {
			$ids[] = $post_id;
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Execute a query with Polylang's documented `lang` argument.
	 *
	 * @param array<string, mixed> $args Base WP_Query arguments.
	 */
	public function query_posts( array $args, string $language ): WP_Query {
		if ( 'all' === $language ) {
			$args['lang'] = '';

			if ( ! current_user_can( 'edit_posts' ) ) {
				$args['post__in'] = array( 0 );
			}
		} elseif ( '' !== $language ) {
			$args['lang'] = $language;
		}

		return new WP_Query( $args );
	}

	/**
	 * Whether the Polylang public API is available.
	 *
	 * Checks both the namespaced and global symbol so unit tests can stub the
	 * function inside this namespace without a real Polylang install.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return function_exists( __NAMESPACE__ . '\\pll_languages_list' ) || function_exists( 'pll_languages_list' );
	}

	/**
	 * Whether Polylang's translation lookup is available.
	 *
	 * Checks both the namespaced and global symbol so unit tests can stub the
	 * function inside this namespace without a real Polylang install.
	 *
	 * @return bool
	 */
	private function is_pll_get_post_translations_active(): bool {
		return function_exists( __NAMESPACE__ . '\\pll_get_post_translations' ) || function_exists( 'pll_get_post_translations' );
	}
}
