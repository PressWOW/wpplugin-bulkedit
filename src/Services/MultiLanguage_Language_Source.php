<?php
/**
 * PressWOW Multi-Language-backed language source.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Query;

final class MultiLanguage_Language_Source implements Language_Source {

	public static function is_available(): bool {
		foreach ( array( 'pwmlang_get_languages', 'pwmlang_get_post_translations', 'pwmlang_with_language', 'pwmlang_with_all_languages' ) as $fn ) {
			if ( ! function_exists( __NAMESPACE__ . '\\' . $fn ) && ! function_exists( $fn ) ) {
				return false;
			}
		}
		return true;
	}

	/** @return array<string, string> */
	public function get_languages(): array {
		$records   = pwmlang_get_languages( true );
		$languages = array();
		foreach ( is_array( $records ) ? $records : array() as $key => $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}
			$code = sanitize_key( (string) ( $record['code'] ?? $key ) );
			if ( '' !== $code && ! isset( $languages[ $code ] ) ) {
				$label              = sanitize_text_field( (string) ( $record['native_name'] ?? $record['name'] ?? $code ) );
				$languages[ $code ] = '' !== $label ? $label : $code;
			}
		}
		return $languages;
	}

	/** @return array<int, int> */
	public function get_post_translation_ids( int $post_id ): array {
		if ( $post_id <= 0 ) {
			return array();
		}
		$translations = pwmlang_get_post_translations( $post_id );
		$ids          = is_array( $translations ) ? array_filter( array_map( 'absint', $translations ) ) : array();
		$ids[]        = $post_id;
		return array_values( array_unique( $ids ) );
	}

	/** @param array<string, mixed> $args */
	public function query_posts( array $args, string $language ): WP_Query {
		if ( '' === $language ) {
			return new WP_Query( $args );
		}

		$args['language'] = $language;
		$callback         = static fn(): WP_Query => new WP_Query( $args );
		$query            = 'all' === $language ? pwmlang_with_all_languages( $callback ) : pwmlang_with_language( $language, $callback );

		if ( $query instanceof WP_Query ) {
			return $query;
		}
		$args['post__in'] = array( 0 );
		return new WP_Query( $args );
	}
}
