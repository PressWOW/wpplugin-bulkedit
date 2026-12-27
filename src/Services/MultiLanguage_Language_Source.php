<?php
/**
 * PressWOW Multi-Language-backed language source.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Query;

/** Uses only the documented PressWOW Multi-Language public PHP API. */
final class MultiLanguage_Language_Source implements Language_Source {

	/**
	 * Whether every required PressWOW Multi-Language public helper is available.
	 *
	 * Checks both the namespaced and global symbol so unit tests can stub the
	 * functions inside this namespace without a real installation.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		foreach ( array( 'pwmlang_get_languages', 'pwmlang_get_post_translations', 'pwmlang_with_language', 'pwmlang_with_all_languages' ) as $function_name ) {
			if ( ! function_exists( __NAMESPACE__ . '\\' . $function_name ) && ! function_exists( $function_name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Map active documented language records to filter labels.
	 *
	 * @return array<string, string>
	 */
	public function get_languages(): array {
		$records   = pwmlang_get_languages( true );
		$languages = array();

		if ( ! is_array( $records ) ) {
			return array();
		}

		foreach ( $records as $key => $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}

			$code = sanitize_key( (string) ( $record['code'] ?? $key ) );
			if ( '' === $code || isset( $languages[ $code ] ) ) {
				continue;
			}

			$label              = sanitize_text_field( (string) ( $record['native_name'] ?? $record['name'] ?? $code ) );
			$languages[ $code ] = '' !== $label ? $label : $code;
		}

		return $languages;
	}

	/**
	 * Expand linked posts through the public translation lookup.
	 *
	 * Integrated and off-mode posts have no translation map and therefore remain
	 * a single-record parent filter.
	 *
	 * @return array<int, int>
	 */
	public function get_post_translation_ids( int $post_id ): array {
		if ( $post_id <= 0 ) {
			return array();
		}

		$translations = pwmlang_get_post_translations( $post_id );
		$ids          = array();

		if ( is_array( $translations ) ) {
			$ids = array_values( array_filter( array_map( 'absint', $translations ) ) );
		}

		if ( ! in_array( $post_id, $ids, true ) ) {
			$ids[] = $post_id;
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Execute the query through the public explicit-language context contracts.
	 *
	 * @param array<string, mixed> $args Base WP_Query arguments.
	 */
	public function query_posts( array $args, string $language ): WP_Query {
		if ( '' === $language ) {
			return new WP_Query( $args );
		}

		$args['language'] = $language;
		$callback         = static fn(): WP_Query => new WP_Query( $args );

		if ( 'all' === $language ) {
			$query = pwmlang_with_all_languages( $callback );
		} else {
			$query = pwmlang_with_language( $language, $callback );
		}

		if ( $query instanceof WP_Query ) {
			return $query;
		}

		// A denied scope must fail closed rather than falling back to an
		// unrestricted administrative query.
		$args['post__in'] = array( 0 );

		return new WP_Query( $args );
	}
}
