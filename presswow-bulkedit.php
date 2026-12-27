<?php
/**
 * Plugin Name: PressWOW Bulk Edit
 * Plugin URI: https://presswow.com/bulkedit
 * Description: Spreadsheet-like inline bulk editing for WordPress posts with auto-save.
 * Version: 4.1.0
 * Requires at least: 7.2
 * Requires PHP: 8.5
 * Author: PressWOW
 * Author URI: https://presswow.com
 * License: MIT
 * Copyright: Copyright (c) 2026 Stefanie Hetjens
 * Text Domain: presswow-bulkedit
 * Domain Path: /languages
 * Update URI: https://console.presswow.com/plugins/presswow-bulkedit
 *
 * @package PressWOW\BulkEdit
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PWBULK_VERSION', '4.1.0' );
define( 'PWBULK_FILE', __FILE__ );
define( 'PWBULK_PATH', plugin_dir_path( __FILE__ ) );
define( 'PWBULK_URL', plugin_dir_url( __FILE__ ) );
define( 'PWBULK_BASENAME', plugin_basename( __FILE__ ) );

require_once PWBULK_PATH . 'src/Generated/Plugin_Kernel.php';

/**
 * Check plugin requirements.
 *
 * @return bool True if requirements are met.
 */
function pwbulk_check_requirements(): bool {
	return \PressWOW\BulkEdit\Generated\Plugin_Kernel::check_requirements();
}

/**
 * Load Composer autoloader.
 *
 * @return bool True if autoloader loaded successfully.
 */
function pwbulk_load_autoloader(): bool {
	return \PressWOW\BulkEdit\Generated\Plugin_Kernel::load_autoloader();
}

/**
 * Initialize the plugin.
 *
 * @return void
 */
function pwbulk_init(): void {
	\PressWOW\BulkEdit\Generated\Plugin_Kernel::boot();
}
add_action( 'plugins_loaded', 'pwbulk_init' );

/**
 * Initialize native updates from PressWOW Console.
 *
 * @return void
 */
function pwbulk_init_update_checker(): void {
	\PressWOW\BulkEdit\Generated\Plugin_Kernel::init_update_checker();
}
add_action( 'init', 'pwbulk_init_update_checker' );

/**
 * Plugin activation hook.
 *
 * PressWOW Bulk Edit does not register rewrite rules or scheduled events.
 *
 * @return void
 */
function pwbulk_activate(): void {
}

/**
 * Plugin deactivation hook.
 *
 * PressWOW Bulk Edit does not register rewrite rules or scheduled events.
 *
 * @return void
 */
function pwbulk_deactivate(): void {
}
\PressWOW\BulkEdit\Generated\Plugin_Kernel::register_lifecycle_hooks( 'pwbulk_activate', 'pwbulk_deactivate' );
