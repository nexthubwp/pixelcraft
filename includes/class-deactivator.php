<?php
/**
 * Deactivation.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Stops background work. Settings, history and image files stay exactly as they are. */
final class Deactivator {

	public static function deactivate(): void {
		Background_Process::unschedule();
		Filesystem::clean_temp( 0 );
	}
}
