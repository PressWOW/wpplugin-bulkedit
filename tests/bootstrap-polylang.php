<?php
/**
 * PHPUnit bootstrap with the real Polylang plugin loaded.
 *
 * @package PressWOW\BulkEdit\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

$wp_phpunit_dir = getenv( 'WP_TESTS_DIR' ) ?: getenv( 'WP_PHPUNIT_DIR' ) ?: '';

if ( '' === $wp_phpunit_dir || ! file_exists( $wp_phpunit_dir . '/includes/functions.php' ) ) {
	if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
		define( 'WP_TESTS_CONFIG_FILE_PATH', dirname( __DIR__ ) . '/tests/wp-config.php' );
	}

	if ( ! getenv( 'WP_CORE_DIR' ) ) {
		putenv( 'WP_CORE_DIR=' . dirname( __DIR__, 4 ) );
	}

	if ( ! getenv( 'WP_TESTS_DB_HOST' ) ) {
		putenv( 'WP_TESTS_DB_HOST=mysql' );
	}

	$wp_phpunit_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $wp_phpunit_dir . '/includes/functions.php';

// WordPress PHPUnit is frontend-shaped; Bulk Edit runs in wp-admin.
if ( ! defined( 'PLL_ADMIN' ) ) {
	define( 'PLL_ADMIN', true );
}

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require WP_PLUGIN_DIR . '/polylang/polylang.php';
		require dirname( __DIR__ ) . '/presswow-bulkedit.php';
	}
);

require $wp_phpunit_dir . '/includes/bootstrap.php';
