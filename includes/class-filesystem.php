<?php
/**
 * Safe file handling inside the uploads folder.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- atomic rename() on the local uploads folder; WP_Filesystem has no atomic replace.

/** Temp files, atomic replacement and path checks. */
final class Filesystem {

	public static function uploads(): array {
		$u = wp_get_upload_dir();
		return array(
			'dir' => untrailingslashit( wp_normalize_path( $u['basedir'] ) ),
			'url' => untrailingslashit( $u['baseurl'] ),
		);
	}

	/** Resolve a path and make sure it is a real file inside the uploads folder (no traversal, no links leading out). */
	public static function inside_uploads( string $path ): string|false {
		$base = realpath( self::uploads()['dir'] );
		$real = realpath( $path );
		if ( ! $base || ! $real || ! is_file( $real ) ) {
			return false;
		}
		$base = trailingslashit( wp_normalize_path( $base ) );
		$real = wp_normalize_path( $real );
		return str_starts_with( $real, $base ) ? $real : false;
	}

	public static function relative( string $path ): string {
		$path = wp_normalize_path( $path );
		foreach ( array_unique( array( self::uploads()['dir'], wp_normalize_path( (string) realpath( self::uploads()['dir'] ) ) ) ) as $base ) {
			if ( $base && str_starts_with( $path, $base . '/' ) ) {
				return substr( $path, strlen( $base ) + 1 );
			}
		}
		return basename( $path );
	}

	/** A folder nobody can browse or run PHP from. */
	public static function protect( string $dir ): bool {
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! is_file( $dir . '/' . $name ) ) {
				@file_put_contents( $dir . '/' . $name, $content );
			}
		}
		return is_writable( $dir );
	}

	/** Same disk as the uploads, so the final rename is atomic. */
	public static function temp_dir(): string|false {
		$dir = self::uploads()['dir'] . '/pixelcraft-temp';
		return self::protect( $dir ) ? $dir : false;
	}

	public static function temp_file( string $ext ): string|\WP_Error {
		$dir = self::temp_dir();
		if ( ! $dir ) {
			return new \WP_Error( 'pixelcraft_temp', __( 'The temporary folder in uploads is not writable.', 'pixelcraft' ) );
		}
		return $dir . '/' . wp_generate_password( 20, false ) . '.' . preg_replace( '/[^a-z0-9]/', '', strtolower( $ext ) );
	}

	/** Put $tmp in place of $dest in one step. The old file stays untouched when anything fails. */
	public static function replace( string $tmp, string $dest ): bool {
		clearstatcache( true, $tmp );
		clearstatcache( true, $dest );
		if ( ! is_file( $tmp ) || ! filesize( $tmp ) ) {
			return false;
		}
		$perms = is_file( $dest ) ? fileperms( $dest ) & 0777 : ( fileperms( dirname( $dest ) ) & 0666 );
		@chmod( $tmp, $perms );
		$ok = @rename( $tmp, $dest );
		if ( ! $ok ) {
			@unlink( $tmp );
		}
		clearstatcache( true, $dest );
		return $ok;
	}

	public static function delete( string $path ): void {
		if ( is_file( $path ) ) {
			@unlink( $path );
		}
	}

	/** Remove leftovers older than $age seconds. @return array{files:int,bytes:int} */
	public static function clean_temp( int $age = HOUR_IN_SECONDS ): array {
		$dir = self::uploads()['dir'] . '/pixelcraft-temp';
		$out = array( 'files' => 0, 'bytes' => 0 );
		foreach ( is_dir( $dir ) ? (array) scandir( $dir ) : array() as $f ) {
			$p = $dir . '/' . $f;
			if ( ! is_file( $p ) || in_array( $f, array( 'index.php', '.htaccess', 'web.config' ), true ) || filemtime( $p ) > time() - $age ) {
				continue;
			}
			$size = (int) filesize( $p );
			if ( @unlink( $p ) ) {
				++$out['files'];
				$out['bytes'] += $size;
			}
		}
		return $out;
	}
}
