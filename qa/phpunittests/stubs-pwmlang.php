<?php
/**
 * PressWOW Multi-Language function stubs loaded on demand in isolated unit tests.
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

if ( ! function_exists( __NAMESPACE__ . '\\pwmlang_get_languages' ) ) {
	function pwmlang_get_languages( bool $active_only = true ): array {
		$GLOBALS['pwbulk_test_pwmlang_calls'][] = array( 'languages', $active_only );

		return $GLOBALS['pwbulk_test_pwmlang_languages'] ?? array();
	}

	function pwmlang_get_post_translations( int $post_id ): array {
		$GLOBALS['pwbulk_test_pwmlang_calls'][] = array( 'translations', $post_id );

		return $GLOBALS['pwbulk_test_pwmlang_translations'][ $post_id ] ?? array();
	}

	function pwmlang_with_language( string $language, callable $callback ): mixed {
		$GLOBALS['pwbulk_test_pwmlang_calls'][] = array( 'with_language', $language );

		return false === ( $GLOBALS['pwbulk_test_pwmlang_language_allowed'] ?? true ) ? null : $callback();
	}

	function pwmlang_with_all_languages( callable $callback ): mixed {
		$GLOBALS['pwbulk_test_pwmlang_calls'][] = array( 'with_all_languages' );

		return false === ( $GLOBALS['pwbulk_test_pwmlang_all_allowed'] ?? true ) ? null : $callback();
	}
}
