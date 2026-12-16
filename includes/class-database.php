<?php
/**
 * Tables and shared queries.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- custom tables; names come from Database::table(), values are prepared.

/** Custom tables: per-image results, jobs, job queue, daily totals, log. */
final class Database {

	public const VERSION = '1';
	public const MIMES   = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'pixelcraft_' . $name;
	}

	public static function tables(): array {
		return array_map( array( self::class, 'table' ), array( 'images', 'jobs', 'queue', 'daily', 'log' ) );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'pixelcraft_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table( 'images' ) . " (
			attachment_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			original_size bigint(20) unsigned NOT NULL DEFAULT 0,
			optimized_size bigint(20) unsigned NOT NULL DEFAULT 0,
			saved bigint(20) NOT NULL DEFAULT 0,
			ratio decimal(5,2) NOT NULL DEFAULT 0,
			mode varchar(20) NOT NULL DEFAULT '',
			files longtext NULL,
			webp_status varchar(20) NOT NULL DEFAULT '',
			webp_size bigint(20) unsigned NOT NULL DEFAULT 0,
			webp_source bigint(20) unsigned NOT NULL DEFAULT 0,
			avif_status varchar(20) NOT NULL DEFAULT '',
			avif_size bigint(20) unsigned NOT NULL DEFAULT 0,
			avif_source bigint(20) unsigned NOT NULL DEFAULT 0,
			backup_path varchar(255) NOT NULL DEFAULT '',
			error text NULL,
			locked_until bigint(20) unsigned NOT NULL DEFAULT 0,
			optimized_at datetime NULL,
			updated_at datetime NULL,
			PRIMARY KEY  (attachment_id),
			KEY status (status),
			KEY optimized_at (optimized_at)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::table( 'jobs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(30) NOT NULL,
			source varchar(20) NOT NULL DEFAULT 'manual',
			status varchar(20) NOT NULL DEFAULT 'running',
			total int(10) unsigned NOT NULL DEFAULT 0,
			done int(10) unsigned NOT NULL DEFAULT 0,
			failed int(10) unsigned NOT NULL DEFAULT 0,
			skipped int(10) unsigned NOT NULL DEFAULT 0,
			saved bigint(20) NOT NULL DEFAULT 0,
			message varchar(255) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			finished_at datetime NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::table( 'queue' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL,
			attachment_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			lease bigint(20) unsigned NOT NULL DEFAULT 0,
			error varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY job_image (job_id,attachment_id),
			KEY job_status (job_id,status),
			KEY status_lease (status,lease)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::table( 'daily' ) . " (
			day date NOT NULL,
			optimized int(10) unsigned NOT NULL DEFAULT 0,
			saved bigint(20) NOT NULL DEFAULT 0,
			webp int(10) unsigned NOT NULL DEFAULT 0,
			avif int(10) unsigned NOT NULL DEFAULT 0,
			failed int(10) unsigned NOT NULL DEFAULT 0,
			restored int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::table( 'log' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(10) NOT NULL DEFAULT 'info',
			event varchar(40) NOT NULL DEFAULT '',
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			message varchar(500) NOT NULL DEFAULT '',
			bytes_before bigint(20) unsigned NOT NULL DEFAULT 0,
			bytes_after bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY attachment_id (attachment_id),
			KEY created_at (created_at)
		) $c;" );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table( 'log' ) ) ) ) ) {
			update_option( 'pixelcraft_db_version', self::VERSION, true );
		}
	}

	/* ---------- images ---------- */

	public static function image( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'images' ) . ' WHERE attachment_id = %d', $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$files        = json_decode( (string) $row['files'], true );
		$row['files'] = is_array( $files ) ? $files : array();
		return $row;
	}

	public static function save_image( int $id, array $data ): void {
		global $wpdb;
		$t = self::table( 'images' );
		if ( isset( $data['files'] ) ) {
			$data['files'] = wp_json_encode( $data['files'] );
		}
		$data['updated_at'] = current_time( 'mysql', true );
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (attachment_id) VALUES (%d)", $id ) );
		$wpdb->update( $t, $data, array( 'attachment_id' => $id ) );
	}

	public static function delete_image( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table( 'images' ), array( 'attachment_id' => $id ) );
		$wpdb->delete( self::table( 'queue' ), array( 'attachment_id' => $id, 'status' => 'pending' ) );
	}

	/** Only one process at a time may touch the files of an image. The lock expires by itself after a crash. */
	public static function lock_image( int $id, int $ttl = 300 ): bool {
		global $wpdb;
		$t = self::table( 'images' );
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (attachment_id) VALUES (%d)", $id ) );
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET locked_until = %d WHERE attachment_id = %d AND locked_until < %d", time() + $ttl, $id, time() ) );
	}

	public static function unlock_image( int $id ): void {
		global $wpdb;
		$wpdb->update( self::table( 'images' ), array( 'locked_until' => 0 ), array( 'attachment_id' => $id ) );
	}

	/* ---------- totals ---------- */

	public static function bump_daily( array $add ): void {
		global $wpdb;
		$add  = array_intersect_key( $add, array_flip( array( 'optimized', 'saved', 'webp', 'avif', 'failed', 'restored' ) ) );
		$cols = array_keys( $add );
		if ( ! $cols ) {
			return;
		}
		$sets = implode( ', ', array_map( static fn( $c ) => "{$c} = {$c} + VALUES({$c})", $cols ) );
		$sql  = 'INSERT INTO ' . self::table( 'daily' ) . ' (day, ' . implode( ', ', $cols ) . ') VALUES (%s' . str_repeat( ', %d', count( $cols ) ) . ') ON DUPLICATE KEY UPDATE ' . $sets;
		$wpdb->query( $wpdb->prepare( $sql, array_merge( array( current_time( 'Y-m-d' ) ), array_map( 'intval', array_values( $add ) ) ) ) );
	}

	public static function daily( int $days ): array {
		global $wpdb;
		$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'daily' ) . ' WHERE day >= %s ORDER BY day', $from ), OBJECT_K );
		$out  = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d     = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$r     = $rows[ $d ] ?? null;
			$day   = array( 'day' => $d ) + array_map( static fn( $k ) => (int) ( $r->$k ?? 0 ), array( 'optimized' => 'optimized', 'saved' => 'saved', 'webp' => 'webp', 'avif' => 'avif', 'failed' => 'failed', 'restored' => 'restored' ) );
			$day['saved'] = max( 0, $day['saved'] ); // Restoring more than was optimized on one day.
			$out[]        = $day;
		}
		return $out;
	}

	public static function mime_sql(): string {
		return "'" . implode( "','", self::MIMES ) . "'";
	}

	/** Real totals, straight from the media library and the results table. */
	public static function stats(): array {
		global $wpdb;
		$t     = self::table( 'images' );
		$m     = self::mime_sql();
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ({$m})" );
		$rows  = $wpdb->get_results( "SELECT i.status, COUNT(*) n, SUM(i.original_size) o, SUM(i.optimized_size) p, SUM(i.saved) s FROM {$t} i INNER JOIN {$wpdb->posts} p ON p.ID = i.attachment_id AND p.post_type = 'attachment' AND p.post_mime_type IN ({$m}) GROUP BY i.status", OBJECT_K );
		$n     = static fn( $s ) => (int) ( $rows[ $s ]->n ?? 0 );
		$conv  = $wpdb->get_row( "SELECT SUM(webp_status='converted') webp, SUM(avif_status='converted') avif, SUM(webp_size) ws, SUM(avif_size) vs, SUM(webp_source) wo, SUM(avif_source) ao FROM {$t}", ARRAY_A );
		$orig  = (int) ( $rows['optimized']->o ?? 0 );
		$opt   = (int) ( $rows['optimized']->p ?? 0 );
		$done  = $n( 'optimized' );
		$skip  = $n( 'skipped' );
		$fail  = $n( 'failed' );
		return array(
			'total'          => $total,
			'optimized'      => $done,
			'skipped'        => $skip,
			'failed'         => $fail,
			'pending'        => max( 0, $total - $done - $skip - $fail ),
			'percent'        => $total ? round( ( $done + $skip ) / $total * 100, 1 ) : 0,
			'original_size'  => $orig,
			'optimized_size' => $opt,
			'saved'          => max( 0, $orig - $opt ),
			'saved_percent'  => $orig ? round( ( $orig - $opt ) / $orig * 100, 1 ) : 0,
			'webp'           => (int) ( $conv['webp'] ?? 0 ),
			'avif'           => (int) ( $conv['avif'] ?? 0 ),
			'webp_size'      => (int) ( $conv['ws'] ?? 0 ),
			'avif_size'      => (int) ( $conv['vs'] ?? 0 ),
			'webp_source'    => (int) ( $conv['wo'] ?? 0 ),
			'avif_source'    => (int) ( $conv['ao'] ?? 0 ),
		);
	}

	/* ---------- named locks ---------- */

	/** Atomic, self-expiring lock in the options table (works on every host and with any object cache). */
	public static function acquire_lock( string $name, int $ttl ): string|false {
		global $wpdb;
		$key   = 'pixelcraft_lock_' . $name;
		$token = wp_generate_password( 12, false );
		$value = ( time() + $ttl ) . ':' . $token;
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $value ) ) ) {
			return $token;
		}
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d", $value, $key, time() ) );
		return $n ? $token : false;
	}

	public static function extend_lock( string $name, string $token, int $ttl ): bool {
		global $wpdb;
		$key = 'pixelcraft_lock_' . $name;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s", ( time() + $ttl ) . ':' . $token, $key, '%:' . $token ) );
		return str_ends_with( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) ), ':' . $token );
	}

	public static function release_lock( string $name, string $token ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", 'pixelcraft_lock_' . $name, '%:' . $token ) );
	}

	public static function lock_held( string $name ): bool {
		global $wpdb;
		$v = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'pixelcraft_lock_' . $name ) );
		return (int) $v >= time();
	}
}
