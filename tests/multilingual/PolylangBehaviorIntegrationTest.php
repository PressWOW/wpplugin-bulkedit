<?php
/** Polylang implementation of the shared behavior contract. */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Tests\Integration;

use PressWOW\BulkEdit\Services\Polylang_Language_Source;
use WP_Query;

require_once __DIR__ . '/ProviderBehaviorTestCase.php';

final class PolylangBehaviorIntegrationTest extends ProviderBehaviorTestCase {

	protected function configure_linked_provider(): void {
		PLL()->model->add_language(
			array(
				'name'           => 'English',
				'slug'           => 'en',
				'locale'         => 'en_US',
				'term_group'     => 0,
				'no_default_cat' => true,
			)
		);
		PLL()->model->add_language(
			array(
				'name'           => 'Deutsch',
				'slug'           => 'de',
				'locale'         => 'de_DE',
				'term_group'     => 1,
				'no_default_cat' => true,
			)
		);
		self::assertInstanceOf( Polylang_Language_Source::class, $this->source() );
		self::assertFalse( function_exists( 'pwmlang_get_languages' ) );
	}

	protected function reset_provider(): void {
		PLL()->model->clean_languages_cache();
		wp_cache_flush();
	}

	protected function assign_language( int $post_id, string $language ): void {
		self::assertTrue( pll_set_post_language( $post_id, $language ) );
	}

	protected function link_posts( int $english, int $german ): void {
		self::assertSame(
			array( 'en' => $english, 'de' => $german ),
			pll_save_post_translations( array( 'en' => $english, 'de' => $german ) )
		);
	}

	protected function assert_selected_query_context( WP_Query $query, string $language ): void {
		self::assertSame( $language, $query->query['lang'] );
		self::assertArrayNotHasKey( 'language', $query->query );
	}

}
