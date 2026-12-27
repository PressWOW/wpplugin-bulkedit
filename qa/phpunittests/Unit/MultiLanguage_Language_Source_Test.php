<?php
/**
 * Unit tests for the PressWOW Multi-Language source and provider selection.
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services {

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

namespace PressWOW\Tests\Unit {

	use PHPUnit\Framework\TestCase;
	use PressWOW\BulkEdit\Plugin;
	use PressWOW\BulkEdit\Services\MultiLanguage_Language_Source;
	use PressWOW\BulkEdit\Services\Neutral_Language_Source;
	use PressWOW\BulkEdit\Services\Polylang_Language_Source;
	use WP_Query;

	final class MultiLanguage_Language_Source_Test extends TestCase {

		protected function tearDown(): void {
			unset(
				$GLOBALS['pwbulk_test_pwmlang_calls'],
				$GLOBALS['pwbulk_test_pwmlang_languages'],
				$GLOBALS['pwbulk_test_pwmlang_translations'],
				$GLOBALS['pwbulk_test_pwmlang_language_allowed'],
				$GLOBALS['pwbulk_test_pwmlang_all_allowed']
			);

			parent::tearDown();
		}

		public function test_selection_prefers_presswow_multilanguage_when_both_providers_are_available(): void {
			self::assertInstanceOf( MultiLanguage_Language_Source::class, Plugin::create_language_source( true, true ) );
		}

		public function test_runtime_detection_selects_presswow_multilanguage_public_api(): void {
			self::assertTrue( MultiLanguage_Language_Source::is_available() );
			self::assertInstanceOf( MultiLanguage_Language_Source::class, Plugin::create_language_source() );
		}

		public function test_selection_uses_polylang_when_it_is_the_only_provider(): void {
			self::assertInstanceOf( Polylang_Language_Source::class, Plugin::create_language_source( false, true ) );
		}

		public function test_selection_uses_neutral_source_when_no_provider_is_available(): void {
			self::assertInstanceOf( Neutral_Language_Source::class, Plugin::create_language_source( false, false ) );
		}

		public function test_maps_documented_active_language_records(): void {
			$GLOBALS['pwbulk_test_pwmlang_languages'] = array(
				'de' => array( 'code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'active' => true ),
				'en' => array( 'code' => 'en', 'name' => 'English', 'native_name' => 'English', 'active' => true ),
				'xx' => 'invalid',
			);

			self::assertSame(
				array( 'de' => 'Deutsch', 'en' => 'English' ),
				( new MultiLanguage_Language_Source() )->get_languages()
			);
			self::assertSame( array( array( 'languages', true ) ), $GLOBALS['pwbulk_test_pwmlang_calls'] );
		}

		public function test_specific_language_query_uses_public_argument_inside_explicit_context(): void {
			$query = ( new MultiLanguage_Language_Source() )->query_posts( array( 'post_type' => 'post' ), 'de' );

			self::assertSame( array( 'post_type' => 'post', 'language' => 'de' ), $query->query );
			self::assertContains( array( 'with_language', 'de' ), $GLOBALS['pwbulk_test_pwmlang_calls'] );
		}

		public function test_integrated_language_query_keeps_the_single_query_result_shape(): void {
			$query = ( new MultiLanguage_Language_Source() )->query_posts( array( 'post__in' => array( 42 ) ), 'en' );

			self::assertSame( array( 42 ), $query->query['post__in'] );
			self::assertSame( 'en', $query->query['language'] );
		}

		public function test_all_language_query_uses_authorized_scope_and_public_argument(): void {
			$query = ( new MultiLanguage_Language_Source() )->query_posts( array( 'post_type' => 'post' ), 'all' );

			self::assertSame( 'all', $query->query['language'] );
			self::assertContains( array( 'with_all_languages' ), $GLOBALS['pwbulk_test_pwmlang_calls'] );
		}

		public function test_denied_language_scope_returns_a_query_that_cannot_disclose_posts(): void {
			$GLOBALS['pwbulk_test_pwmlang_language_allowed'] = false;

			$query = ( new MultiLanguage_Language_Source() )->query_posts( array( 'post_type' => 'post' ), 'de' );

			self::assertSame( array( 0 ), $query->query['post__in'] );
		}

		public function test_denied_all_language_scope_returns_a_query_that_cannot_disclose_posts(): void {
			$GLOBALS['pwbulk_test_pwmlang_all_allowed'] = false;

			$query = ( new MultiLanguage_Language_Source() )->query_posts( array( 'post_type' => 'post' ), 'all' );

			self::assertSame( array( 0 ), $query->query['post__in'] );
		}

		public function test_linked_parent_expansion_uses_public_translation_lookup(): void {
			$GLOBALS['pwbulk_test_pwmlang_translations'][42] = array( 'en' => 42, 'de' => 43 );

			self::assertSame(
				array( 42, 43 ),
				( new MultiLanguage_Language_Source() )->get_post_translation_ids( 42 )
			);
		}

		public function test_integrated_or_off_parent_expansion_stays_a_single_record(): void {
			self::assertSame( array( 42 ), ( new MultiLanguage_Language_Source() )->get_post_translation_ids( 42 ) );
		}

		public function test_current_language_query_leaves_provider_context_and_arguments_untouched(): void {
			$query = ( new MultiLanguage_Language_Source() )->query_posts( array( 'post_type' => 'post' ), '' );

			self::assertSame( array( 'post_type' => 'post' ), $query->query );
			self::assertSame( array(), $GLOBALS['pwbulk_test_pwmlang_calls'] ?? array() );
		}
	}
}
