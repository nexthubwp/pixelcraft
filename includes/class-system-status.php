<?php
/**
 * Server capabilities.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Every value is measured on this server when it is asked for. */
final class System_Status {

	public static function report( bool $fresh = false ): array {
		if ( $fresh ) {
			delete_transient( 'pixelcraft_write_webp' );
			delete_transient( 'pixelcraft_write_avif' );
		}
		$gd      = extension_loaded( 'gd' );
		$im      = Image_Engine::has_imagick();
		$uploads = Filesystem::uploads();
		$temp    = Filesystem::temp_dir();
		$bg      = Background_Process::status( $fresh );
		$webp    = Image_Engine::supports( 'image/webp' );
		$avif    = Image_Engine::supports( 'image/avif' );
		$row     = static fn( string $id, string $label, string $state, string $value, string $help = '' ) => compact( 'id', 'label', 'state', 'value', 'help' );
		$yes     = __( 'Available', 'pixelcraft' );
		$no      = __( 'Not available', 'pixelcraft' );
		$writable = wp_is_writable( $uploads['dir'] );

		$checks = array(
			$row( 'php', __( 'PHP version', 'pixelcraft' ), 'ok', PHP_VERSION ),
			$row( 'wordpress', __( 'WordPress version', 'pixelcraft' ), 'ok', get_bloginfo( 'version' ) ),
			$row( 'imagick', 'Imagick', $im ? 'ok' : ( $gd ? 'warn' : 'bad' ), $im ? ( preg_match( '/ImageMagick ([\d.\-]+)/', \Imagick::getVersion()['versionString'], $m ) ? $m[1] : $yes ) : $no, $im ? '' : __( 'Recommended: better PNG and GIF results and full colour profile support.', 'pixelcraft' ) ),
			$row( 'gd', 'GD', $gd ? 'ok' : ( $im ? 'warn' : 'bad' ), $gd ? gd_info()['GD Version'] : $no ),
			$row( 'webp', __( 'WebP support', 'pixelcraft' ), $webp ? 'ok' : 'bad', $webp ? $yes : $no, $webp ? '' : __( 'Ask your host for GD or Imagick with WebP.', 'pixelcraft' ) ),
			$row( 'avif', __( 'AVIF support', 'pixelcraft' ), $avif ? 'ok' : 'warn', $avif ? $yes : $no, $avif ? '' : __( 'Optional. This server cannot write AVIF files.', 'pixelcraft' ) ),
			$row( 'uploads', __( 'Uploads folder', 'pixelcraft' ), $writable ? 'ok' : 'bad', $writable ? __( 'Writable', 'pixelcraft' ) : __( 'Not writable', 'pixelcraft' ) ),
			$row( 'temp', __( 'Temporary folder', 'pixelcraft' ), $temp ? 'ok' : 'bad', $temp ? __( 'Writable', 'pixelcraft' ) : __( 'Not writable', 'pixelcraft' ) ),
			$row( 'memory', __( 'PHP memory limit', 'pixelcraft' ), wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) >= 128 * MB_IN_BYTES || '-1' === ini_get( 'memory_limit' ) ? 'ok' : 'warn', (string) ini_get( 'memory_limit' ) ),
		);

		if ( ! $bg['enabled'] ) {
			$checks[] = $row( 'background', __( 'Background processing', 'pixelcraft' ), 'warn', __( 'Off', 'pixelcraft' ), __( 'Images are processed only while the PixelCraft dashboard is open.', 'pixelcraft' ) );
		} elseif ( $bg['ok'] ) {
			$checks[] = $row( 'background', __( 'Background processing', 'pixelcraft' ), 'ok', __( 'Working', 'pixelcraft' ) );
		} else {
			$checks[] = $row(
				'background',
				__( 'Background processing', 'pixelcraft' ),
				'warn',
				__( 'Limited', 'pixelcraft' ),
				/* translators: %s: error message. */
				sprintf( __( 'This site cannot send requests to itself (%s). WP-Cron and the open dashboard do the work instead.', 'pixelcraft' ), $bg['message'] )
			);
		}
		return array(
			'checks'  => $checks,
			'webp'    => $webp,
			'avif'    => $avif,
			'imagick' => $im,
			'gd'      => $gd,
			'server'  => self::server(),
			'cron'    => $bg['cron'] ? gmdate( 'c', $bg['cron'] ) : null,
		);
	}

	public static function server(): string {
		$s = strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ?? '' ) ) );
		foreach ( array( 'litespeed', 'nginx', 'apache', 'iis' ) as $n ) {
			if ( str_contains( $s, $n ) ) {
				return $n;
			}
		}
		return 'other';
	}

	/** Real problems that need attention. */
	public static function notices(): array {
		$out   = array();
		$add   = static function ( string $id, string $level, string $text, string $link = '' ) use ( &$out ) {
			$out[] = compact( 'id', 'level', 'text', 'link' );
		};
		$stats = Database::stats();
		if ( ! Image_Engine::has_imagick() && ! extension_loaded( 'gd' ) ) {
			$add( 'no-lib', 'error', __( 'Neither GD nor Imagick is installed, so images cannot be processed.', 'pixelcraft' ), 'tools' );
		}
		if ( ! Plugin::may_replace_files() ) {
			$add( 'consent', 'info', __( 'PixelCraft needs your permission before it replaces image files.', 'pixelcraft' ), 'overview' );
		}
		if ( $stats['failed'] ) {
			/* translators: %s: number of images. */
			$add( 'failed', 'warning', sprintf( _n( '%s image could not be optimized.', '%s images could not be optimized.', $stats['failed'], 'pixelcraft' ), number_format_i18n( $stats['failed'] ) ), 'media?status=failed' );
		}
		if ( Settings::get( 'webp_enabled' ) && ! Image_Engine::supports( 'image/webp' ) ) {
			$add( 'webp', 'warning', __( 'WebP is switched on, but this server cannot create WebP files.', 'pixelcraft' ), 'tools' );
		}
		$lazy = Settings::get( 'lazy_enabled' ) ? Lazy_Load::conflicts() : array();
		if ( $lazy ) {
			/* translators: %s: plugin names. */
			$add( 'lazy', 'info', sprintf( __( '%s can also lazy-load images. Use only one lazy loader.', 'pixelcraft' ), implode( ', ', $lazy ) ), 'lazy-load' );
		}
		foreach ( Bulk_Optimizer::current()['open'] as $j ) {
			if ( 'paused' === $j['status'] && $j['message'] ) {
				$add( 'job-' . $j['id'], 'warning', $j['label'] . ': ' . $j['message'], 'bulk' );
			}
		}
		return (array) apply_filters( 'pixelcraft_notices', $out );
	}
}
