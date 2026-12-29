<?php
/**
 * Unit tests for PressWOW Multi-Language and neutral language sources.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PressWOW\BulkEdit\Plugin;
use PressWOW\BulkEdit\Services\MultiLanguage_Language_Source;
use PressWOW\BulkEdit\Services\Neutral_Language_Source;

/**
 * Isolated per-test processes prevent namespace-level provider stubs from leaking into WP integration suites.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class MultiLanguage_Language_Source_Test extends TestCase {

	private function load_provider_stubs(): void {
		require_once dirname( __DIR__ ) . '/stubs-pwmlang.php';
	}

	public function test_neutral_source_is_selected_when_provider_unavailable_and_passes_queries_through(): void {
		self::assertFalse( MultiLanguage_Language_Source::is_available() );

		$source = Plugin::create_language_source();
		self::assertInstanceOf( Neutral_Language_Source::class, $source );
		self::assertSame( array(), $source->get_languages() );
		self::assertSame( array( 42 ), $source->get_post_translation_ids( 42 ) );
		self::assertSame( array(), $source->get_post_translation_ids( 0 ) );
		self::assertSame( array( 'post_type' => 'post' ), $source->query_posts( array( 'post_type' => 'post' ), 'de' )->query );
	}

	public function test_runtime_detection_selects_multilanguage_and_maps_active_languages(): void {
		$this->load_provider_stubs();

		self::assertTrue( MultiLanguage_Language_Source::is_available() );
		self::assertInstanceOf( MultiLanguage_Language_Source::class, Plugin::create_language_source() );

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

	public function test_queries_use_explicit_provider_scopes_and_leave_current_language_untouched(): void {
		$this->load_provider_stubs();
		$source = new MultiLanguage_Language_Source();

		$current = $source->query_posts( array( 'post_type' => 'post' ), '' );
		self::assertSame( array( 'post_type' => 'post' ), $current->query );
		self::assertSame( array(), $GLOBALS['pwbulk_test_pwmlang_calls'] ?? array() );

		$specific = $source->query_posts( array( 'post_type' => 'post', 'post__in' => array( 42 ) ), 'de' );
		self::assertSame( array( 'post_type' => 'post', 'post__in' => array( 42 ), 'language' => 'de' ), $specific->query );
		self::assertContains( array( 'with_language', 'de' ), $GLOBALS['pwbulk_test_pwmlang_calls'] );

		$all = $source->query_posts( array( 'post_type' => 'post' ), 'all' );
		self::assertSame( 'all', $all->query['language'] );
		self::assertContains( array( 'with_all_languages' ), $GLOBALS['pwbulk_test_pwmlang_calls'] );
	}

	public function test_denied_language_and_all_language_scopes_fail_closed(): void {
		$this->load_provider_stubs();
		$source = new MultiLanguage_Language_Source();

		$GLOBALS['pwbulk_test_pwmlang_language_allowed'] = false;
		$denied_lang                                     = $source->query_posts( array( 'post_type' => 'post' ), 'de' );
		self::assertSame( array( 0 ), $denied_lang->query['post__in'] );

		$GLOBALS['pwbulk_test_pwmlang_all_allowed'] = false;
		$denied_all                                 = $source->query_posts( array( 'post_type' => 'post' ), 'all' );
		self::assertSame( array( 0 ), $denied_all->query['post__in'] );
	}

	public function test_parent_translation_expansion_returns_group_or_single_record(): void {
		$this->load_provider_stubs();
		$source = new MultiLanguage_Language_Source();

		self::assertSame( array( 42 ), $source->get_post_translation_ids( 42 ) );

		$GLOBALS['pwbulk_test_pwmlang_translations'][42] = array( 'en' => 42, 'de' => 43 );
		self::assertSame( array( 42, 43 ), $source->get_post_translation_ids( 42 ) );
	}
}
