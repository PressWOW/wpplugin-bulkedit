<?php
/**
 * Behavioral bootstrap and release-configuration tests.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Structure_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_release_config_excludes_plugin_specific_non_runtime_files(): void {
		$config = require $this->plugin_dir . '/bin/build-config.php';

		self::assertIsArray( $config );

		$exclusions = $config['extra_release_exclusions'] ?? array();

		self::assertContains( 'phpunit-multilanguage.xml.dist', $exclusions );
		self::assertContains( 'phpunit-polylang.xml.dist', $exclusions );
	}

	public function test_plugin_bootstrap_loads_console_client_without_composer_after_requirements_fail(): void {
		$assertion = <<<'PHP'
$wrappers_exist = function_exists( 'pwbulk_check_requirements' )
	&& function_exists( 'pwbulk_load_autoloader' )
	&& function_exists( 'pwbulk_init' )
	&& function_exists( 'pwbulk_init_update_checker' )
	&& function_exists( 'pwbulk_activate' )
	&& function_exists( 'pwbulk_deactivate' );

exit(
	! file_exists( __DIR__ . '/vendor/autoload.php' )
	&& $wrappers_exist
	&& 1 === count( $GLOBALS['actions']['admin_notices'] ?? array() )
	&& class_exists( PressWOW\BulkEdit\Generated\Console_Update_Client::class, false )
	&& 3 === count( $GLOBALS['filters'] )
	&& isset(
		$GLOBALS['filters']['update_plugins_console.presswow.com'],
		$GLOBALS['filters']['plugins_api'],
		$GLOBALS['filters']['upgrader_pre_download']
	)
		? 0
		: 1
);
PHP;

		$this->assert_bootstrap_probe_passes( true, $assertion );
	}

	public function test_plugin_bootstrap_fails_safely_when_console_client_is_missing(): void {
		$assertion = <<<'PHP'
exit(
	! file_exists( __DIR__ . '/vendor/autoload.php' )
	&& ! class_exists( PressWOW\BulkEdit\Generated\Console_Update_Client::class, false )
	&& 0 === count( $GLOBALS['filters'] )
		? 0
		: 1
);
PHP;

		$this->assert_bootstrap_probe_passes( false, $assertion );
	}

	public function test_deactivate_is_a_clean_noop_without_flushing_rewrite_rules(): void {
		$assertion = <<<'PHP'
$GLOBALS['pwbulk_flush_calls'] = 0;
PressWOW\BulkEdit\Generated\Plugin_Kernel::lifecycle( 'pwbulk_activate' );
PressWOW\BulkEdit\Generated\Plugin_Kernel::lifecycle( 'pwbulk_deactivate' );

exit( 0 === $GLOBALS['pwbulk_flush_calls'] ? 0 : 1 );
PHP;

		$this->assert_bootstrap_probe_passes( true, $assertion );
	}

	private function assert_bootstrap_probe_passes( bool $include_console_client, string $assertion_code ): void {
		$fixture   = sys_get_temp_dir() . '/pwbulk-bootstrap-' . bin2hex( random_bytes( 6 ) );
		$generated = $fixture . '/src/Generated';

		self::assertTrue( mkdir( $generated, 0775, true ) );
		self::assertTrue( copy( $this->plugin_dir . '/presswow-bulkedit.php', $fixture . '/presswow-bulkedit.php' ) );
		self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Plugin_Kernel.php', $generated . '/Plugin_Kernel.php' ) );
		if ( $include_console_client ) {
			self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Console_Update_Client.php', $generated . '/Console_Update_Client.php' ) );
		}

		$probe = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
$wp_version          = '6.9';
$GLOBALS['actions'] = array();
$GLOBALS['filters'] = array();

function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return ''; }
function plugin_basename( string $file ): string { return 'presswow-bulkedit/' . basename( $file ); }
function add_action( string $hook, callable $callback ): void { $GLOBALS['actions'][ $hook ][] = $callback; }
function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void { $GLOBALS['filters'][ $hook ] = array( $callback, $priority, $accepted_args ); }
function register_activation_hook( string $file, callable $callback ): void {}
function register_deactivation_hook( string $file, callable $callback ): void {}
function __( string $message ): string { return $message; }
function esc_html( string $message ): string { return $message; }
function esc_html__( string $message ): string { return $message; }
function flush_rewrite_rules(): void {
	$GLOBALS['pwbulk_flush_calls'] = ( $GLOBALS['pwbulk_flush_calls'] ?? 0 ) + 1;
}

require __DIR__ . '/presswow-bulkedit.php';
($GLOBALS['actions']['plugins_loaded'][0])();
($GLOBALS['actions']['init'][0])();

PHP
			. $assertion_code . "\n";

		try {
			self::assertIsInt( file_put_contents( $fixture . '/probe.php', $probe ) );
			$output = array();
			$code   = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $fixture . '/probe.php' ) . ' 2>&1', $output, $code );

			self::assertSame( 0, $code, implode( "\n", $output ) );
		} finally {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $fixture, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $entry ) {
				$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
			}
			rmdir( $fixture );
		}
	}
}
