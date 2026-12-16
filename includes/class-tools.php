<?php
/**
 * Maintenance tools.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- custom tables; names come from Database::table(), values are prepared.

/** Scan and repair. Long work runs in steps: each call returns the cursor for the next one (0 = finished). */
final class Tools {

	private const STEP = 100;

	/** What is in the library and what still needs work. Also finds attachments whose file is gone. */
	public static function scan( int $cursor ): array {
		global $wpdb;
		$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN (" . Database::mime_sql() . ') AND ID > %d ORDER BY ID LIMIT %d', $cursor, self::STEP ) );
		$missing = 0;
		foreach ( $ids as $id ) {
			$missing += Image_Optimizer::files( (int) $id ) ? 0 : 1;
		}
		$out = array( 'next' => count( $ids ) === self::STEP ? (int) end( $ids ) : 0, 'checked' => count( $ids ), 'missing' => $missing );
		if ( ! $out['next'] ) {
			$out['pending']      = Bulk_Optimizer::count( 'optimize' );
			$out['pending_webp'] = Bulk_Optimizer::count( 'webp' );
		}
		return $out;
	}

	/** Compare the stored results with the files on disk and correct them. */
	public static function rebuild( int $cursor ): array {
		global $wpdb;
		$t   = Database::table( 'images' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$t} WHERE attachment_id > %d ORDER BY attachment_id LIMIT %d", $cursor, self::STEP ) );
		$out = array( 'next' => count( $ids ) === self::STEP ? (int) end( $ids ) : 0, 'checked' => count( $ids ), 'fixed' => 0, 'removed' => 0 );
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( 'attachment' !== get_post_type( $id ) ) {
				Database::delete_image( $id );
				++$out['removed'];
				continue;
			}
			$row   = Database::image( $id );
			$files = Image_Optimizer::files( $id );
			$keep  = array();
			foreach ( $files as $name => $f ) {
				$r = $row['files'][ $name ] ?? null;
				if ( ! $r ) {
					continue;
				}
				clearstatcache( true, $f['path'] );
				if ( isset( $r['hash'] ) && md5_file( $f['path'] ) !== $r['hash'] ) {
					// Replaced by someone else since: it counts as a new, unoptimized file.
					$n = (int) filesize( $f['path'] );
					$r = array( 'size' => $f['size'], 'before' => $n, 'after' => $n, 'hash' => '', 'mode' => '' );
				}
				foreach ( array( 'webp', 'avif' ) as $x ) {
					$copy = Image_Converter::path( $f['path'], $x );
					if ( is_file( $copy ) ) {
						$r[ $x ] = (int) filesize( $copy );
					} elseif ( ! empty( $r[ $x ] ) ) {
						unset( $r[ $x ] );
					}
				}
				$keep[ $name ] = $r;
			}
			$before = array_sum( array_column( $keep, 'before' ) );
			$after  = array_sum( array_column( $keep, 'after' ) );
			$data   = array( 'files' => $keep, 'original_size' => $before, 'optimized_size' => $after, 'saved' => $before - $after, 'ratio' => $before ? round( ( $before - $after ) / $before * 100, 2 ) : 0 );
			foreach ( array( 'webp', 'avif' ) as $x ) {
				$data[ $x . '_size' ] = array_sum( array_column( $keep, $x ) );
				if ( 'converted' === $row[ $x . '_status' ] && ! $data[ $x . '_size' ] ) {
					$data[ $x . '_status' ] = '';
					$data[ $x . '_source' ] = 0;
				}
			}
			if ( 'optimized' === $row['status'] && $data['saved'] <= 0 ) {
				$data['status'] = 'pending';
			}
			foreach ( $data as $k => $v ) {
				// Loose comparison on purpose: the database returns strings.
				if ( $row[ $k ] != $v ) { // phpcs:ignore Universal.Operators.StrictComparisons
					Database::save_image( $id, $data );
					++$out['fixed'];
					break;
				}
			}
		}
		return $out;
	}
}
