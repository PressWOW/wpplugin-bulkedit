<?php
/**
 * Unit tests for the Polylang language source mapping.
 *
 * Polylang is not installed in this workspace, so its public function is stubbed
 * inside the plugin namespace. Because PHP resolves an unqualified function call
 * to the current namespace before the global one, the stub below is what
 * Polylang_Language_Source actually calls during these tests.
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services {

	/**
	 * Namespaced stub for Polylang's pll_languages_list().
	 *
	 * Behaviour is driven by $GLOBALS['pwbulk_test_pll'] so each test can model a
	 * different Polylang configuration without redefining the function.
	 *
	 * @param array<string, mixed> $args Query arguments (only 'fields' is used).
	 * @return mixed
	 */
	function pll_languages_list( array $args = array() ) {
		$fields = $args['fields'] ?? 'slug';

		return $GLOBALS['pwbulk_test_pll'][ $fields ] ?? array();
	}

	/**
	 * Namespaced stub for Polylang's pll_get_post_translations().
	 *
	 * Behaviour is driven by $GLOBALS['pwbulk_test_pll_translations'] so each test
	 * can model a translation group without redefining the function.
	 *
	 * @param int $post_id Post ID.
	 * @return mixed
	 */
	function pll_get_post_translations( int $post_id ) {
		return $GLOBALS['pwbulk_test_pll_translations'][ $post_id ] ?? array();
	}
}

namespace {

	if ( ! function_exists( 'sanitize_key' ) ) {
		/**
		 * Minimal sanitize_key() shim for the pure unit suite (no WordPress).
		 *
		 * @param string $key Raw key.
		 * @return string
		 */
		function sanitize_key( $key ): string {
			$key = strtolower( (string) $key );

			return (string) preg_replace( '/[^a-z0-9_\-]/', '', $key );
		}
	}

	if ( ! function_exists( 'absint' ) ) {
		/**
		 * Minimal absint() shim for the pure unit suite.
		 *
		 * @param mixed $maybeint Value to coerce.
		 * @return int
		 */
		function absint( $maybeint ): int {
			return abs( (int) $maybeint );
		}
	}

	if ( ! function_exists( 'sanitize_text_field' ) ) {
		/**
		 * Minimal sanitize_text_field() shim for the pure unit suite.
		 *
		 * @param string $str Raw text.
		 * @return string
		 */
		function sanitize_text_field( $str ): string {
			return trim( (string) preg_replace( '/\s+/', ' ', (string) $str ) );
		}
	}

	if ( ! function_exists( 'current_user_can' ) ) {
		/** Minimal current_user_can() shim for the pure unit suite. */
		function current_user_can( string $capability ): bool {
			return 'edit_posts' === $capability && ( $GLOBALS['pwbulk_test_can_edit_posts'] ?? true );
		}
	}
}

namespace PressWOW\Tests\Unit {

	use PHPUnit\Framework\TestCase;
	use PressWOW\BulkEdit\Services\Polylang_Language_Source;

	final class Polylang_Language_Source_Test extends TestCase {

		protected function tearDown(): void {
			unset( $GLOBALS['pwbulk_test_pll'], $GLOBALS['pwbulk_test_pll_translations'], $GLOBALS['pwbulk_test_can_edit_posts'] );

			parent::tearDown();
		}

		/**
		 * @param array<string, mixed> $config Polylang field => return value map.
		 */
		private function configure_polylang( array $config ): void {
			$GLOBALS['pwbulk_test_pll'] = $config;
		}

		public function test_maps_slugs_to_names_in_order(): void {
			$this->configure_polylang(
				array(
					'slug' => array( 'en', 'de', 'fr' ),
					'name' => array( 'English', 'Deutsch', 'Français' ),
				)
			);

			$source = new Polylang_Language_Source();

			self::assertSame(
				array(
					'en' => 'English',
					'de' => 'Deutsch',
					'fr' => 'Français',
				),
				$source->get_languages()
			);
		}

		public function test_returns_empty_when_no_languages_configured(): void {
			$this->configure_polylang(
				array(
					'slug' => array(),
					'name' => array(),
				)
			);

			self::assertSame( array(), ( new Polylang_Language_Source() )->get_languages() );
		}

		public function test_falls_back_to_slug_labels_when_name_count_mismatches(): void {
			$this->configure_polylang(
				array(
					'slug' => array( 'en', 'de' ),
					'name' => array( 'English' ),
				)
			);

			self::assertSame(
				array(
					'en' => 'en',
					'de' => 'de',
				),
				( new Polylang_Language_Source() )->get_languages()
			);
		}

		public function test_falls_back_to_slug_labels_when_names_not_array(): void {
			$this->configure_polylang(
				array(
					'slug' => array( 'en' ),
					'name' => 'broken',
				)
			);

			self::assertSame( array( 'en' => 'en' ), ( new Polylang_Language_Source() )->get_languages() );
		}

		public function test_deduplicates_repeated_slugs_keeping_first_label(): void {
			$this->configure_polylang(
				array(
					'slug' => array( 'en', 'en' ),
					'name' => array( 'English', 'English (US)' ),
				)
			);

			self::assertSame( array( 'en' => 'English' ), ( new Polylang_Language_Source() )->get_languages() );
		}

		public function test_skips_empty_and_non_scalar_slug_entries(): void {
			$this->configure_polylang(
				array(
					'slug' => array( 'en', '', array( 'nope' ), 'de' ),
					'name' => array( 'English', 'Skip', 'Skip', 'Deutsch' ),
				)
			);

			self::assertSame(
				array(
					'en' => 'English',
					'de' => 'Deutsch',
				),
				( new Polylang_Language_Source() )->get_languages()
			);
		}

		public function test_uses_slug_when_name_entry_is_empty(): void {
			$this->configure_polylang(
				array(
					'slug' => array( 'en', 'de' ),
					'name' => array( '', 'Deutsch' ),
				)
			);

			self::assertSame(
				array(
					'en' => 'en',
					'de' => 'Deutsch',
				),
				( new Polylang_Language_Source() )->get_languages()
			);
		}

		public function test_returns_empty_when_slug_list_is_not_an_array(): void {
			$this->configure_polylang(
				array(
					'slug' => 'not-an-array',
					'name' => array( 'English' ),
				)
			);

			self::assertSame( array(), ( new Polylang_Language_Source() )->get_languages() );
		}

		public function test_translation_ids_return_group_including_self(): void {
			$GLOBALS['pwbulk_test_pll_translations'] = array(
				42 => array(
					'en' => 42,
					'de' => 43,
					'fr' => 44,
				),
			);

			self::assertSame(
				array( 42, 43, 44 ),
				( new Polylang_Language_Source() )->get_post_translation_ids( 42 )
			);
		}

		public function test_translation_ids_append_self_when_missing_from_group(): void {
			$GLOBALS['pwbulk_test_pll_translations'] = array(
				42 => array( 'de' => 43 ),
			);

			self::assertSame(
				array( 43, 42 ),
				( new Polylang_Language_Source() )->get_post_translation_ids( 42 )
			);
		}

		public function test_translation_ids_fall_back_to_self_without_translations(): void {
			self::assertSame(
				array( 42 ),
				( new Polylang_Language_Source() )->get_post_translation_ids( 42 )
			);
		}

		public function test_translation_ids_empty_for_invalid_post(): void {
			self::assertSame( array(), ( new Polylang_Language_Source() )->get_post_translation_ids( 0 ) );
		}

		public function test_specific_language_query_preserves_polylang_lang_argument(): void {
			$query = ( new Polylang_Language_Source() )->query_posts( array( 'post_type' => 'post' ), 'de' );

			self::assertSame( 'de', $query->query['lang'] );
			self::assertArrayNotHasKey( 'language', $query->query );
		}

		public function test_all_language_query_preserves_empty_polylang_lang_argument(): void {
			$query = ( new Polylang_Language_Source() )->query_posts( array( 'post_type' => 'post' ), 'all' );

			self::assertSame( '', $query->query['lang'] );
		}

		public function test_all_language_query_fails_closed_without_edit_posts(): void {
			$GLOBALS['pwbulk_test_can_edit_posts'] = false;

			$query = ( new Polylang_Language_Source() )->query_posts( array( 'post_type' => 'post' ), 'all' );

			self::assertSame( '', $query->query['lang'] );
			self::assertSame( array( 0 ), $query->query['post__in'] );
		}

		public function test_current_language_query_preserves_polylang_default_context(): void {
			$query = ( new Polylang_Language_Source() )->query_posts( array( 'post_type' => 'post' ), '' );

			self::assertArrayNotHasKey( 'lang', $query->query );
		}
	}
}
