<?php
/**
 * Next-generation copies next to the original files.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/**
 * photo.jpg gets photo.jpg.webp beside it. The original is never changed or removed, so browsers without support
 * and every existing link keep working. PixelCraft Pro registers AVIF through the same filter.
 */
final class Image_Converter {

	public static function init(): void {
		add_filter( 'wp_delete_file', array( self::class, 'on_delete_file' ) );
	}

	/** @return array<string,array{mime:string,label:string,quality:int,options:array}> */
	public static function formats(): array {
		$formats = array();
		if ( Settings::get( 'webp_enabled' ) ) {
			$formats['webp'] = array(
				'mime'    => 'image/webp',
				'label'   => 'WebP',
				'quality' => (int) Settings::get( 'webp_quality' ),
				'options' => array(),
			);
		}
		return (array) apply_filters( 'pixelcraft_conversion_formats', $formats );
	}

	public static function path( string $source, string $format ): string {
		return $source . '.' . $format;
	}

	/**
	 * Convert every size of an attachment.
	 *
	 * Args: locked (caller holds the lock), resize (target for the main file), record (write to the database), job_id.
	 * @return array{status:string,message:string,size:int,source:int,files:array<string,int>,count:int}
	 */
	public static function convert( int $id, string $format, array $args = array() ): array {
		$args += array( 'locked' => false, 'resize' => null, 'record' => true, 'job_id' => 0 );
		$f     = self::formats()[ $format ] ?? null;
		if ( ! $f ) {
			return self::result( 'blocked', __( 'This format is switched off.', 'pixelcraft' ) );
		}
		if ( ! Image_Engine::supports( $f['mime'] ) ) {
			/* translators: %s: format name. */
			return self::result( 'blocked', sprintf( __( 'This server cannot create %s files.', 'pixelcraft' ), $f['label'] ) );
		}
		if ( ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) {
			return self::result( 'skipped', __( 'Only JPEG and PNG images are converted.', 'pixelcraft' ) );
		}
		if ( ! $args['locked'] && ! Database::lock_image( $id ) ) {
			return self::result( 'busy', __( 'This image is being processed right now.', 'pixelcraft' ) );
		}
		try {
			$r = self::run( $id, $format, $f, $args );
		} catch ( \Throwable $e ) {
			$r = self::result( 'failed', Logger::redact( $e->getMessage() ) );
		} finally {
			if ( ! $args['locked'] ) {
				Database::unlock_image( $id );
			}
		}
		if ( $args['record'] ) {
			$row  = Database::image( $id );
			$data = self::merge_record( array( 'files' => $row['files'] ?? array() ), $format, $r );
			Database::save_image( $id, $data );
		}
		$ctx = array( 'attachment_id' => $id, 'job_id' => $args['job_id'], 'before' => $r['source'], 'after' => $r['size'] );
		if ( 'failed' === $r['status'] ) {
			Logger::error( $format . '_failed', $r['message'], $ctx );
		} elseif ( $r['count'] ) {
			Logger::add( $format . '_converted', '', $ctx );
			Database::bump_daily( array( $format => 1 ) );
			do_action( 'pixelcraft_converted', $id, $format, $r );
		}
		return $r;
	}

	private static function result( string $status, string $message = '', int $size = 0, int $source = 0, array $files = array(), int $count = 0, array $hashes = array() ): array {
		return compact( 'status', 'message', 'size', 'source', 'files', 'count', 'hashes' );
	}

	private static function run( int $id, string $format, array $f, array $args ): array {
		$files = Image_Optimizer::files( $id );
		if ( ! $files ) {
			return self::result( 'failed', __( 'The image file is missing from the uploads folder.', 'pixelcraft' ) );
		}
		if ( ! Settings::get( 'optimize_thumbnails' ) ) {
			$files = array_slice( $files, 0, 1, true );
		}
		$done   = array();
		$size   = 0;
		$source = 0;
		$count  = 0;
		$larger = 0;
		$errors = array();
		$hashes = array();
		foreach ( $files as $name => $file ) {
			$info = Image_Engine::inspect( $file['path'] );
			if ( is_wp_error( $info ) ) {
				$errors[] = $info->get_error_message();
				continue;
			}
			if ( ! in_array( $info['mime'], array( 'image/jpeg', 'image/png' ), true ) || Image_Optimizer::animated( $file['path'], $info['mime'] ) ) {
				continue;
			}
			if ( ! Image_Engine::has_imagick() && self::wide_gamut( $file['path'], $info['mime'] ) ) {
				$errors[] = __( 'This photo has a special colour profile that GD cannot carry over. Conversion needs Imagick.', 'pixelcraft' );
				continue;
			}
			$h = Image_Engine::load( $file['path'], $info, true );
			if ( ! is_wp_error( $h ) && $args['resize'] && 'full' === $file['size'] ) {
				$t = $args['resize'];
				$h = Image_Engine::resize( $h, $t['width'], $t['height'], $t['crop'], $t['sharpen'] );
			}
			if ( is_wp_error( $h ) ) {
				$errors[] = $h->get_error_message();
				continue;
			}
			if ( 'imagick' === $h['lib'] && \Imagick::COLORSPACE_CMYK === $h['img']->getImageColorspace() ) {
				$h['img']->transformImageColorspace( \Imagick::COLORSPACE_SRGB );
			}
			$tmp = Image_Engine::encode( $h, $f['mime'], array( 'quality' => $f['quality'] ) + $f['options'] );
			Image_Engine::free( $h );
			if ( is_wp_error( $tmp ) ) {
				$errors[] = $tmp->get_error_message();
				continue;
			}
			$n    = (int) filesize( $tmp );
			$was  = (int) filesize( $file['path'] );
			$dest = self::path( $file['path'], $format );
			if ( $n >= $was && ! ( $args['resize'] && 'full' === $file['size'] ) ) {
				// A copy that is larger than the original helps nobody.
				Filesystem::delete( $tmp );
				Filesystem::delete( $dest );
				$done[ $name ] = 0;
				++$larger;
				continue;
			}
			if ( ! Filesystem::replace( $tmp, $dest ) ) {
				$errors[] = __( 'The converted file could not be saved.', 'pixelcraft' );
				continue;
			}
			$done[ $name ]   = $n;
			$hashes[ $name ] = md5_file( $file['path'] );
			$size         += $n;
			$source       += $was;
			++$count;
		}
		if ( $count ) {
			return self::result( 'converted', implode( ' ', array_unique( $errors ) ), $size, $source, $done, $count, $hashes );
		}
		if ( $errors ) {
			return self::result( 'failed', implode( ' ', array_unique( $errors ) ), 0, 0, $done );
		}
		/* translators: %s: format name. */
		return self::result( 'skipped', $larger ? sprintf( __( 'The original is already smaller than a %s copy.', 'pixelcraft' ), $f['label'] ) : '', 0, 0, $done );
	}

	/** Add a conversion result to the data that is saved for an image. */
	public static function merge_record( array $data, string $format, array $r ): array {
		if ( 'busy' === $r['status'] || 'blocked' === $r['status'] ) {
			return $data;
		}
		$data[ $format . '_status' ] = $r['status'];
		$data[ $format . '_size' ]   = $r['size'];
		$data[ $format . '_source' ] = $r['source'];
		foreach ( $r['files'] as $name => $n ) {
			$data['files'][ $name ]            = $data['files'][ $name ] ?? array();
			$data['files'][ $name ][ $format ] = $n;
			if ( isset( $r['hashes'][ $name ] ) ) {
				$data['files'][ $name ]['source_hash'] = $r['hashes'][ $name ];
			}
		}
		return $data;
	}

	private static function wide_gamut( string $path, string $mime ): bool {
		$d = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( 'image/png' === $mime ) {
			$c = Image_Bytes::png_parse( $d );
			return $c && in_array( 'iCCP', array_column( $c, 0 ), true );
		}
		$icc = Image_Bytes::jpeg_icc( $d );
		return '' !== $icc && ! str_contains( $icc, 'sRGB' ) && ! str_contains( $icc, "s\0R\0G\0B" );
	}

	/** Remove copies whose source file was replaced by someone else (e.g. regenerated thumbnails). */
	public static function drop_stale( int $id, array $row ): void {
		foreach ( Image_Optimizer::files( $id ) as $name => $f ) {
			$known = array_filter( array( $row['files'][ $name ]['hash'] ?? '', $row['files'][ $name ]['source_hash'] ?? '' ) );
			if ( $known && ! in_array( md5_file( $f['path'] ), $known, true ) ) {
				self::delete_copies( $f['path'] );
			}
		}
	}

	public static function delete_copies( string $path ): void {
		foreach ( array( 'webp', 'avif' ) as $ext ) {
			Filesystem::delete( self::path( $path, $ext ) );
		}
	}

	/** WordPress deletes an image file: its copies go too. */
	public static function on_delete_file( mixed $file ): mixed {
		if ( is_string( $file ) && preg_match( '/\.(jpe?g|png)$/i', $file ) ) {
			$full = path_is_absolute( $file ) ? $file : Filesystem::uploads()['dir'] . '/' . $file;
			$real = Filesystem::inside_uploads( $full );
			if ( $real ) {
				self::delete_copies( $real );
			}
		}
		return $file;
	}

	/** Delete all copies of one format for an attachment. */
	public static function remove( int $id, string $format ): void {
		$row = Database::image( $id );
		foreach ( Image_Optimizer::files( $id ) as $f ) {
			Filesystem::delete( self::path( $f['path'], $format ) );
		}
		if ( $row ) {
			foreach ( $row['files'] as &$r ) {
				unset( $r[ $format ] );
			}
			unset( $r );
			Database::save_image( $id, array( 'files' => $row['files'], $format . '_status' => '', $format . '_size' => 0, $format . '_source' => 0 ) );
		}
	}
}
