<?php
/**
 * Event log.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Writes and reads the optimization log. */
final class Logger {

	public static function add( string $event, string $message = '', array $ctx = array() ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Database::table( 'log' ),
			array(
				'level'         => $ctx['level'] ?? 'info',
				'event'         => substr( $event, 0, 40 ),
				'attachment_id' => (int) ( $ctx['attachment_id'] ?? 0 ),
				'job_id'        => (int) ( $ctx['job_id'] ?? 0 ),
				'message'       => mb_substr( self::redact( $message ), 0, 500 ),
				'bytes_before'  => (int) ( $ctx['before'] ?? 0 ),
				'bytes_after'   => (int) ( $ctx['after'] ?? 0 ),
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	public static function error( string $event, string $message, array $ctx = array() ): void {
		self::add( $event, $message, array( 'level' => 'error' ) + $ctx );
	}

	/** Server paths do not belong in a log that is shown on screen. */
	public static function redact( string $message ): string {
		return str_replace( array( wp_normalize_path( ABSPATH ), ABSPATH ), '', $message );
	}

	public static function query( array $args ): array {
		global $wpdb;
		$t     = Database::table( 'log' );
		$where = '1=1';
		$vals  = array();
		if ( in_array( $args['level'] ?? '', array( 'info', 'error', 'warning' ), true ) ) {
			$where .= ' AND level = %s';
			$vals[] = $args['level'];
		}
		if ( ! empty( $args['attachment_id'] ) ) {
			$where .= ' AND attachment_id = %d';
			$vals[] = (int) $args['attachment_id'];
		}
		$per    = min( 100, max( 1, (int) ( $args['per_page'] ?? 25 ) ) );
		$page   = max( 1, (int) ( $args['page'] ?? 1 ) );
		$sql    = "SELECT COUNT(*) FROM {$t} WHERE {$where}";
		$total  = (int) $wpdb->get_var( $vals ? $wpdb->prepare( $sql, $vals ) : $sql ); // phpcs:ignore WordPress.DB
		$vals[] = $per;
		$vals[] = ( $page - 1 ) * $per;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( $rows as &$r ) {
			$r['title'] = $r['attachment_id'] ? ( get_the_title( (int) $r['attachment_id'] ) ?: '#' . $r['attachment_id'] ) : '';
			foreach ( array( 'id', 'attachment_id', 'job_id', 'bytes_before', 'bytes_after' ) as $k ) {
				$r[ $k ] = (int) $r[ $k ];
			}
			$r['created_at'] = mysql_to_rfc3339( $r['created_at'] ) . 'Z';
		}
		return array( 'items' => $rows, 'total' => $total, 'pages' => (int) ceil( $total / $per ) );
	}

	public static function prune( ?int $days = null ): int {
		global $wpdb;
		$days ??= (int) Settings::get( 'log_days' );
		$t      = Database::table( 'log' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}
}
