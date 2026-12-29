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

\PressWOW\BulkEdit\Generated\Plugin_Kernel::register_hooks();
\PressWOW\BulkEdit\Generated\Plugin_Kernel::register_lifecycle_hooks( null, null );
