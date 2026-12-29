<?php
/**
 * Plugin-specific boot smoke and release-configuration tests.
 *
 * Shared Plugin_Kernel and Console_Update_Client contracts are verified centrally
 * in workspace root `scripts/tests/plugin-kernel-test.php`.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Structure_Test extends TestCase {
	public function test_release_config_excludes_plugin_specific_non_runtime_files(): void {
		$config = require dirname( __DIR__, 3 ) . '/bin/build-config.php';

		self::assertIsArray( $config );
		self::assertContains( 'phpunit-multilanguage.xml.dist', $config['extra_release_exclusions'] ?? array() );
	}

	public function test_entry_file_defines_constants_wires_kernel_hooks_and_registers_no_lifecycle_hooks(): void {
		$plugin_dir = dirname( __DIR__, 3 );
		$probe      = sprintf(
			<<<'PHP'
declare( strict_types=1 );
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['actions'] = array();
$GLOBALS['lifecycle'] = 0;
function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return 'https://example.test/wp-content/plugins/presswow-bulkedit/'; }
function plugin_basename( string $file ): string { return 'presswow-bulkedit/' . basename( $file ); }
function add_action( string $hook, callable $callback ): void { $GLOBALS['actions'][ $hook ][] = $callback; }
function register_activation_hook( string $file, callable $callback ): void { ++$GLOBALS['lifecycle']; }
function register_deactivation_hook( string $file, callable $callback ): void { ++$GLOBALS['lifecycle']; }
require %s;
$ok = defined( 'PWBULK_VERSION' ) && defined( 'PWBULK_FILE' ) && defined( 'PWBULK_PATH' ) && defined( 'PWBULK_URL' ) && defined( 'PWBULK_BASENAME' )
	&& 1 === count( $GLOBALS['actions']['plugins_loaded'] ?? array() )
	&& 1 === count( $GLOBALS['actions']['init'] ?? array() )
	&& 0 === $GLOBALS['lifecycle'];
exit( $ok ? 0 : 1 );
PHP,
			var_export( $plugin_dir . '/presswow-bulkedit.php', true )
		);

		$output = array();
		$code   = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $probe ) . ' 2>&1', $output, $code );

		self::assertSame( 0, $code, implode( "\n", $output ) );
	}
}
