<?php
/**
 * Optimizes one media library item: the main file and every generated size.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** The per-image workflow: check, compute, back up (Pro), replace, record. */
final class Image_Optimizer {

	public static function init(): void {
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'on_metadata' ), 50, 2 );
		add_action( 'delete_attachment', array( Database::class, 'delete_image' ) );
	}

	/** New upload, or thumbnails were regenerated. */
	public static function on_metadata( mixed $meta, int $id ): mixed {
		if ( ! in_array( get_post_mime_type( $id ), Database::MIMES, true ) ) {
			return $meta;
		}
		$row = Database::image( $id );
		if ( $row && $row['files'] ) {
			Image_Converter::drop_stale( $id, $row );
		}
		if ( Settings::get( 'auto_optimize' ) && Plugin::may_replace_files() ) {
			Bulk_Optimizer::enqueue_upload( $id );
		}
		return $meta;
	}

	/** Existing files of an attachment, main file first, each path once. @return array<string,array{path:string,size:string}> keyed by file name */
	public static function files( int $id ): array {
		$main = get_attached_file( $id );
		$main = $main ? Filesystem::inside_uploads( $main ) : false;
		if ( ! $main ) {
			return array();
		}
		$out  = array( basename( $main ) => array( 'path' => $main, 'size' => 'full' ) );
		$meta = wp_get_attachment_metadata( $id );
		foreach ( is_array( $meta ) ? (array) ( $meta['sizes'] ?? array() ) : array() as $name => $s ) {
			$f = basename( (string) ( $s['file'] ?? '' ) );
			$p = $f ? Filesystem::inside_uploads( dirname( $main ) . '/' . $f ) : false;
			if ( $p && ! isset( $out[ $f ] ) ) {
				$out[ $f ] = array( 'path' => $p, 'size' => (string) $name );
			}
		}
		return $out;
	}

	/** Compression options from the settings. PixelCraft Pro extends them with its profiles. */
	public static function options( int $id = 0 ): array {
		$s = Settings::all();
		return (array) apply_filters(
			'pixelcraft_encode_options',
			array(
				'mode'               => $s['mode'],
				'quality'            => $s['jpeg_quality'],
				'webp_input_quality' => $s['webp_input_quality'],
				'png_colors'         => 'lossy' === $s['mode'] && $s['png_lossy'] ? 256 : 0,
				'progressive'        => true,
				'chroma'             => '420',
				'keep_meta'          => false,
				'max_diff'           => 0.02,
			),
			$id
		);
	}

	/** Is this attachment something the optimizer may work on? */
	public static function check( int $id ): bool|\WP_Error {
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new \WP_Error( 'pixelcraft_not_found', __( 'This image does not exist.', 'pixelcraft' ), array( 'status' => 404 ) );
		}
		$map = array( 'image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' );
		$fmt = $map[ get_post_mime_type( $id ) ] ?? '';
		if ( ! $fmt ) {
			return new \WP_Error( 'pixelcraft_skip', __( 'This file type is not supported.', 'pixelcraft' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( $fmt, Settings::get( 'formats' ), true ) ) {
			return new \WP_Error( 'pixelcraft_skip', __( 'This format is switched off in Settings.', 'pixelcraft' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Optimize an attachment.
	 *
	 * @return array{status:string,message:string,before:int,after:int,saved:int}
	 */
	public static function optimize( int $id, array $args = array() ): array {
		if ( ! Plugin::may_replace_files() ) {
			return self::result( 'blocked', __( 'Allow PixelCraft to replace your image files first.', 'pixelcraft' ) );
		}
		$ok = self::check( $id );
		if ( is_wp_error( $ok ) ) {
			if ( 'pixelcraft_not_found' !== $ok->get_error_code() && in_array( get_post_mime_type( $id ), Database::MIMES, true ) ) {
				Database::save_image( $id, array( 'status' => 'skipped', 'error' => $ok->get_error_message() ) );
			}
			return self::result( 'skipped', $ok->get_error_message() );
		}
		if ( ! Database::lock_image( $id ) ) {
			return self::result( 'busy', __( 'This image is being processed right now.', 'pixelcraft' ) );
		}
		try {
			$r = self::run( $id, $args );
		} catch ( \Throwable $e ) {
			$r = self::fail( $id, Logger::redact( $e->getMessage() ), $args );
		} finally {
			Database::unlock_image( $id );
		}
		return $r;
	}

	private static function result( string $status, string $message = '', int $before = 0, int $after = 0, int $saved = 0 ): array {
		return compact( 'status', 'message', 'before', 'after', 'saved' );
	}

	private static function fail( int $id, string $message, array $args ): array {
		$row = Database::image( $id );
		// An earlier successful result stays valid: the files on disk did not change.
		$status = $row && 'optimized' === $row['status'] ? 'optimized' : 'failed';
		Database::save_image( $id, array( 'status' => $status, 'error' => $message ) );
		Database::bump_daily( array( 'failed' => 1 ) );
		Logger::error( 'optimize_failed', $message, array( 'attachment_id' => $id, 'job_id' => $args['job_id'] ?? 0 ) );
		return self::result( 'failed', $message );
	}

	private static function run( int $id, array $args ): array {
		$files = self::files( $id );
		if ( ! $files ) {
			return self::fail( $id, __( 'The image file is missing from the uploads folder.', 'pixelcraft' ), $args );
		}
		$s = Settings::all();
		if ( ! $s['optimize_thumbnails'] ) {
			$files = array_slice( $files, 0, 1, true );
		}
		$o      = self::options( $id );
		$row    = Database::image( $id );
		$known  = $row['files'] ?? array();
		$record = array();
		$todo   = array(); // file name => [ path, tmp, size, width?, height? ].
		$notes  = array();
		$resize = null;

		foreach ( $files as $name => $f ) {
			$info = Image_Engine::inspect( $f['path'] );
			if ( is_wp_error( $info ) ) {
				if ( 'full' === $f['size'] ) {
					self::discard( $todo );
					return self::fail( $id, $info->get_error_message(), $args );
				}
				$notes[] = $f['size'] . ': ' . $info->get_error_message();
				continue;
			}
			$size = (int) filesize( $f['path'] );
			$hash = md5_file( $f['path'] );
			$old  = $known[ $name ] ?? null;
			$same = $old && ( $old['hash'] ?? '' ) === $hash;
			// "before" is the size of the file as the user uploaded it, even after a second run.
			$record[ $name ] = array(
				'size'   => $f['size'],
				'before' => $same ? (int) $old['before'] : $size,
				'after'  => $size,
				'hash'   => $hash,
				'mode'   => $same ? $old['mode'] : '',
			);
			if ( isset( $old['source_hash'] ) ) {
				$record[ $name ]['source_hash'] = $old['source_hash'];
			}
			if ( isset( $old['webp'] ) && ( $same || empty( $old['hash'] ) ) ) {
				$record[ $name ]['webp'] = $old['webp'];
			}
			if ( isset( $old['avif'] ) && ( $same || empty( $old['hash'] ) ) ) {
				$record[ $name ]['avif'] = $old['avif'];
			}

			$target = 'full' === $f['size'] && 'image/gif' !== $info['mime'] && ! self::animated( $f['path'], $info['mime'] ) ? Image_Resizer::target( $id, $info ) : null;
			// Never squeeze a lossy result a second time: quality would drop with every run.
			$done = $same && ( 'lossy' === $old['mode'] || ( 'lossless' === $old['mode'] && 'lossless' === $o['mode'] ) );
			if ( $done && ! $target ) {
				continue;
			}
			if ( $target ) {
				$new = Image_Resizer::make( $f['path'], $info, $target, $o );
				if ( is_wp_error( $new ) ) {
					self::discard( $todo );
					return self::fail( $id, $new->get_error_message(), $args );
				}
				$resize = $target;
				// PNG can still be made smaller; JPEG and WebP already have the final quality.
				if ( 'image/png' === $info['mime'] ) {
					$more = Image_Engine::compress( $new['file'], array( 'width' => $new['width'], 'height' => $new['height'] ) + $info, $o );
					if ( is_array( $more ) ) {
						Filesystem::delete( $new['file'] );
						$new = $more + $new;
						$new['file'] = $more['file'];
						$new['size'] = $more['size'];
					}
				}
				$todo[ $name ] = $new + array( 'path' => $f['path'] );
				continue;
			}
			$new = Image_Engine::compress( $f['path'], $info, $o );
			if ( is_wp_error( $new ) ) {
				if ( 'full' === $f['size'] ) {
					if ( in_array( $new->get_error_code(), array( 'pixelcraft_skip', 'pixelcraft_too_large', 'pixelcraft_memory', 'pixelcraft_cmyk' ), true ) ) {
						$notes[] = $new->get_error_message();
						continue;
					}
					self::discard( $todo );
					return self::fail( $id, $new->get_error_message(), $args );
				}
				$notes[] = $f['size'] . ': ' . $new->get_error_message();
				continue;
			}
			if ( null === $new ) {
				$record[ $name ]['mode'] = $o['mode'];
				continue;
			}
			$todo[ $name ] = $new + array( 'path' => $f['path'] );
		}

		// Convert from the untouched source, before it is compressed, so quality is lost only once.
		$conv = array();
		foreach ( (array) apply_filters( 'pixelcraft_auto_formats', $s['webp_enabled'] && $s['webp_auto'] ? array( 'webp' ) : array() ) as $format ) {
			$conv[ $format ] = Image_Converter::convert( $id, $format, array( 'locked' => true, 'resize' => $resize, 'record' => false, 'job_id' => $args['job_id'] ?? 0 ) );
		}

		if ( $todo ) {
			/** PixelCraft Pro stores the backup here. An error stops the run before any file is touched. */
			$go = apply_filters( 'pixelcraft_before_replace', true, $id, $files );
			if ( is_wp_error( $go ) ) {
				self::discard( $todo );
				return self::fail( $id, $go->get_error_message(), $args );
			}
		}

		$meta     = wp_get_attachment_metadata( $id );
		$touched  = false;
		$replaced = 0;
		foreach ( $todo as $name => $t ) {
			if ( ! Filesystem::replace( $t['file'], $t['path'] ) ) {
				$notes[] = $record[ $name ]['size'] . ': ' . __( 'the file could not be replaced (check folder permissions)', 'pixelcraft' );
				continue;
			}
			++$replaced;
			$record[ $name ]['after'] = $t['size'];
			$record[ $name ]['hash']  = md5_file( $t['path'] );
			$record[ $name ]['mode']  = $o['mode'];
			if ( is_array( $meta ) ) {
				if ( 'full' === $record[ $name ]['size'] ) {
					$meta['filesize'] = $t['size'];
					if ( isset( $t['width'] ) ) {
						$meta['width']  = $t['width'];
						$meta['height'] = $t['height'];
					}
				}
				foreach ( (array) ( $meta['sizes'] ?? array() ) as $k => $sz ) {
					if ( ( $sz['file'] ?? '' ) === $name ) {
						$meta['sizes'][ $k ]['filesize'] = $t['size'];
					}
				}
				$touched = true;
			}
			do_action( 'pixelcraft_file_replaced', $t['path'], $id );
		}
		if ( $touched ) {
			wp_update_attachment_metadata( $id, $meta );
		}
		if ( $todo && ! $replaced ) {
			return self::fail( $id, __( 'No file could be replaced. Check the permissions of the uploads folder.', 'pixelcraft' ), $args );
		}

		$before = array_sum( array_column( $record, 'before' ) );
		$after  = array_sum( array_column( $record, 'after' ) );
		$saved  = $before - $after;
		$status = $replaced || $saved > 0 ? 'optimized' : 'skipped';
		$msg    = implode( ' ', $notes );
		if ( 'skipped' === $status && '' === $msg ) {
			$msg = __( 'Already as small as possible.', 'pixelcraft' );
		}
		$data = array(
			'status'         => $status,
			'original_size'  => $before,
			'optimized_size' => $after,
			'saved'          => $saved,
			'ratio'          => $before ? round( $saved / $before * 100, 2 ) : 0,
			'mode'           => $o['mode'],
			'files'          => $record,
			'error'          => $msg,
		);
		if ( $replaced ) {
			$data['optimized_at'] = current_time( 'mysql', true );
		}
		foreach ( $conv as $format => $c ) {
			$data = Image_Converter::merge_record( $data, $format, $c );
		}
		Database::save_image( $id, $data );

		if ( $replaced ) {
			// Savings of this run only, so running twice never counts twice.
			$was  = $row ? (int) $row['saved'] : 0;
			$gain = $saved - ( $row && 'optimized' === $row['status'] ? $was : 0 );
			Database::bump_daily( array( 'optimized' => 1, 'saved' => max( 0, $gain ) ) );
			Logger::add( 'optimized', $msg, array( 'attachment_id' => $id, 'job_id' => $args['job_id'] ?? 0, 'before' => $before, 'after' => $after ) );
			/** Fires after an image was optimized. */
			do_action( 'pixelcraft_optimized', $id, $data );
			return self::result( 'optimized', $msg, $before, $after, max( 0, $gain ) );
		}
		return self::result( 'skipped', $msg, $before, $after );
	}

	public static function animated( string $path, string $mime ): bool {
		return match ( $mime ) {
			'image/webp' => Image_Bytes::webp_is_animated( (string) file_get_contents( $path ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			'image/png'  => Image_Bytes::png_is_animated( (string) file_get_contents( $path ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			default      => false,
		};
	}

	private static function discard( array $todo ): void {
		foreach ( $todo as $t ) {
			Filesystem::delete( $t['file'] );
		}
	}
}
