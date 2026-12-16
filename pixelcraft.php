<?php
/**
 * Plugin Name:       PixelCraft
 * Description:       Optimize Images. Accelerate Websites. Compress, convert, resize and lazy-load your images on your own server.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            NextPress
 * Author URI:        https://nexthubwp.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pixelcraft
 * Domain Path:       /languages
 *
 * @package PixelCraft
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A second copy of the plugin must never cause a fatal "cannot redeclare" error.
if ( defined( 'PIXELCRAFT_VERSION' ) ) {
	return;
}

define( 'PIXELCRAFT_VERSION', '1.0.0' );
define( 'PIXELCRAFT_API_VERSION', 1 ); // Raised when the extension API used by PixelCraft Pro changes incompatibly.
define( 'PIXELCRAFT_FILE', __FILE__ );
define( 'PIXELCRAFT_DIR', plugin_dir_path( __FILE__ ) );
define( 'PIXELCRAFT_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'PixelCraft needs PHP 8.1 or newer and was not loaded.', 'pixelcraft' ) . '</p></div>';
		}
	);
	return;
}

spl_autoload_register(
	static function ( $class_name ) {
		if ( ! str_starts_with( $class_name, 'PixelCraft\\' ) ) {
			return;
		}
		$name = strtolower( str_replace( '_', '-', substr( $class_name, 11 ) ) );
		$file = PIXELCRAFT_DIR . 'includes/class-' . $name . '.php';
		if ( preg_match( '/^[a-z0-9\-]+$/', $name ) && is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'PixelCraft\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PixelCraft\\Deactivator', 'deactivate' ) );

PixelCraft\Plugin::instance()->boot();
