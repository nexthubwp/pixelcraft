<?php
/**
 * Activation.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Runs once when the plugin is activated. Multisite sub-sites create their tables on first load (Database::maybe_upgrade). */
final class Activator {

	public static function activate(): void {
		Database::install();
		Settings::install();
		Filesystem::temp_dir();
		Background_Process::schedule();
	}
}
