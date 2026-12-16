<?php
/**
 * Wires the modules together.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Plugin container. */
final class Plugin {

	private static ?Plugin $instance = null;
	private bool $booted             = false;

	public static function instance(): Plugin {
		self::$instance ??= new self();
		return self::$instance;
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( Database::class, 'maybe_upgrade' ), 1 );
		Background_Process::init();
		Image_Optimizer::init();
		Image_Converter::init();
		Frontend::init();
		Lazy_Load::init();
		Media_Library::init();
		Rest_Api::init();
		Svg_Sanitizer::init();
		if ( is_admin() ) {
			Admin::init();
		}

		/** Extension point: PixelCraft Pro attaches its modules here. */
		add_action( 'plugins_loaded', static fn() => do_action( 'pixelcraft_loaded' ), 20 );
	}

	/** Capability needed for the dashboard and every site-wide action. */
	public static function capability(): string {
		return (string) apply_filters( 'pixelcraft_capability', 'manage_options' );
	}

	/**
	 * Replacing files in the uploads folder always needs the site owner's explicit permission.
	 * "replace" = agreed that originals are replaced. "backup" = agreed only while a backup is being kept (PixelCraft Pro).
	 */
	public static function may_replace_files(): bool {
		$consent = (string) Settings::get( 'replace_consent' );
		return 'replace' === $consent || ( 'backup' === $consent && self::backups_active() );
	}

	public static function backups_active(): bool {
		return (bool) apply_filters( 'pixelcraft_backups_active', false );
	}
}
