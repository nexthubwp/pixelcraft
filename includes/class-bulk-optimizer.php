<?php
/**
 * Jobs: scan the library, queue images, pause, resume, cancel, retry.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- custom tables; names come from Database::table(), values are prepared.

/** Job state lives in the database, so a closed browser tab or a server restart never loses progress. */
final class Bulk_Optimizer {

	public const MAX_ATTEMPTS = 3;

	/**
	 * Job types: label, handler( int $attachment_id, array $job ): array{status,message?,saved?}, scan SQL condition.
	 * PixelCraft Pro adds its own types (AVIF, restore).
	 */
	public static function types(): array {
		return (array) apply_filters(
			'pixelcraft_job_types',
			array(
				'optimize' => array(
					'label'   => __( 'Optimize images', 'pixelcraft' ),
					'handler' => static fn( int $id, array $job ) => Image_Optimizer::optimize( $id, array( 'job_id' => (int) $job['id'] ) ),
					'where'   => "(i.status IS NULL OR i.status IN ('pending','failed'))",
					'guard'   => static fn() => Plugin::may_replace_files() ? true : new \WP_Error( 'pixelcraft_consent_required', __( 'Allow PixelCraft to replace your image files first.', 'pixelcraft' ), array( 'status' => 409 ) ),
				),
				'webp'     => array(
					'label'   => __( 'Convert to WebP', 'pixelcraft' ),
					'handler' => static fn( int $id, array $job ) => Image_Converter::convert( $id, 'webp', array( 'job_id' => (int) $job['id'] ) ),
					'where'   => "p.post_mime_type IN ('image/jpeg','image/png') AND (i.webp_status IS NULL OR i.webp_status IN ('','failed'))",
					'guard'   => static function () {
						if ( ! Settings::get( 'webp_enabled' ) ) {
							return new \WP_Error( 'pixelcraft_webp_off', __( 'WebP is switched off in Settings.', 'pixelcraft' ), array( 'status' => 409 ) );
						}
						return Image_Engine::supports( 'image/webp' ) ? true : new \WP_Error( 'pixelcraft_unsupported', __( 'This server cannot create WebP files.', 'pixelcraft' ), array( 'status' => 409 ) );
					},
				),
			)
		);
	}

	/** How many images a job of this type would process now. */
	public static function count( string $type ): int {
		global $wpdb;
		$t = self::types()[ $type ] ?? null;
		return $t ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN " . Database::table( 'images' ) . " i ON i.attachment_id = p.ID WHERE p.post_type = 'attachment' AND p.post_mime_type IN (" . Database::mime_sql() . ") AND {$t['where']}" ) : 0;
	}

	/** Start a job. Only one job per type can be open, so the same image is never queued twice. */
	public static function start( string $type, string $source = 'manual' ): array|\WP_Error {
		global $wpdb;
		$t = self::types()[ $type ] ?? null;
		if ( ! $t ) {
			return new \WP_Error( 'pixelcraft_bad_job', __( 'Unknown job type.', 'pixelcraft' ), array( 'status' => 400 ) );
		}
		$guard = call_user_func( $t['guard'] );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		$lock = Database::acquire_lock( 'start', 60 );
		if ( ! $lock ) {
			return new \WP_Error( 'pixelcraft_busy', __( 'Another job is being prepared. Try again in a moment.', 'pixelcraft' ), array( 'status' => 409 ) );
		}
		try {
			$open = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'jobs' ) . " WHERE type = %s AND source <> 'upload' AND status IN ('running','paused') LIMIT 1", $type ) );
			if ( $open ) {
				return new \WP_Error( 'pixelcraft_job_exists', __( 'This job is already running.', 'pixelcraft' ), array( 'status' => 409, 'job_id' => (int) $open ) );
			}
			$id = self::create( $type, $source );
			// One statement, so libraries with hundreds of thousands of images are queued without loading them into PHP.
			$n = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . Database::table( 'queue' ) . " (job_id, attachment_id) SELECT %d, p.ID FROM {$wpdb->posts} p LEFT JOIN " . Database::table( 'images' ) . " i ON i.attachment_id = p.ID WHERE p.post_type = 'attachment' AND p.post_mime_type IN (" . Database::mime_sql() . ") AND {$t['where']} ORDER BY p.ID DESC", $id ) );
			$n = (int) $n;
			if ( ! $n ) {
				$wpdb->delete( Database::table( 'jobs' ), array( 'id' => $id ) );
				return new \WP_Error( 'pixelcraft_nothing', __( 'Nothing to do: every image is already processed.', 'pixelcraft' ), array( 'status' => 409 ) );
			}
			$wpdb->update( Database::table( 'jobs' ), array( 'total' => $n ), array( 'id' => $id ) );
		} finally {
			Database::release_lock( 'start', $lock );
		}
		Logger::add( 'job_started', $t['label'], array( 'job_id' => $id ) );
		Background_Process::dispatch();
		return self::get( $id );
	}

	private static function create( string $type, string $source ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->insert( Database::table( 'jobs' ), array( 'type' => $type, 'source' => $source, 'created_by' => get_current_user_id(), 'created_at' => $now, 'updated_at' => $now ) );
		return (int) $wpdb->insert_id;
	}

	/** Queue specific images (bulk action in the media library, uploads). */
	public static function enqueue( string $type, array $ids, string $source = 'manual' ): int|\WP_Error {
		global $wpdb;
		$t     = self::types()[ $type ] ?? null;
		$guard = $t ? call_user_func( $t['guard'] ) : new \WP_Error( 'pixelcraft_bad_job', __( 'Unknown job type.', 'pixelcraft' ), array( 'status' => 400 ) );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		$ids = array_values( array_filter( array_unique( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$job = 'upload' === $source ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'jobs' ) . " WHERE type = %s AND source = 'upload' AND status = 'running' LIMIT 1", $type ) ) : 0;
		$job = $job ?: self::create( $type, $source );
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			$vals = implode( ',', array_map( static fn( $i ) => $wpdb->prepare( '(%d,%d)', $job, $i ), $chunk ) );
			$wpdb->query( 'INSERT INTO ' . Database::table( 'queue' ) . " (job_id, attachment_id) VALUES {$vals} ON DUPLICATE KEY UPDATE status = IF(status = 'processing', status, 'pending'), attempts = 0" );
		}
		self::sync( $job );
		Background_Process::dispatch();
		return $job;
	}

	public static function enqueue_upload( int $id ): void {
		self::enqueue( 'optimize', array( $id ), 'upload' );
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$j = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'jobs' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return $j ? self::format( $j ) : null;
	}

	private static function format( array $j ): array {
		foreach ( array( 'id', 'total', 'done', 'failed', 'skipped', 'saved', 'created_by' ) as $k ) {
			$j[ $k ] = (int) $j[ $k ];
		}
		$j['processed'] = $j['done'] + $j['failed'] + $j['skipped'];
		$j['remaining'] = max( 0, $j['total'] - $j['processed'] );
		$j['percent']   = $j['total'] ? round( $j['processed'] / $j['total'] * 100, 1 ) : 0;
		$j['label']     = self::types()[ $j['type'] ]['label'] ?? $j['type'];
		foreach ( array( 'created_at', 'updated_at', 'finished_at' ) as $k ) {
			$j[ $k ] = $j[ $k ] ? mysql_to_rfc3339( $j[ $k ] ) . 'Z' : null;
		}
		return $j;
	}

	/** Open jobs plus the most recent finished one. */
	public static function current(): array {
		global $wpdb;
		$t    = Database::table( 'jobs' );
		$open = $wpdb->get_results( "SELECT * FROM {$t} WHERE status IN ('running','paused') ORDER BY id DESC LIMIT 20", ARRAY_A );
		$last = $wpdb->get_results( "SELECT * FROM {$t} WHERE status IN ('completed','cancelled') ORDER BY finished_at DESC, id DESC LIMIT 1", ARRAY_A );
		return array( 'open' => array_map( array( self::class, 'format' ), $open ), 'last' => $last ? self::format( $last[0] ) : null );
	}

	public static function history( int $page = 1, int $per = 20 ): array {
		global $wpdb;
		$t     = Database::table( 'jobs' );
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( max( 1, $page ) - 1 ) * $per ), ARRAY_A );
		return array( 'items' => array_map( array( self::class, 'format' ), $rows ), 'total' => $total, 'pages' => (int) ceil( $total / $per ) );
	}

	/** Images of a job that failed, with the reason. */
	public static function failures( int $job, int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT attachment_id, error, attempts FROM ' . Database::table( 'queue' ) . " WHERE job_id = %d AND status = 'failed' ORDER BY id DESC LIMIT %d", $job, $limit ), ARRAY_A );
		return array_map( static fn( $r ) => array( 'id' => (int) $r['attachment_id'], 'title' => get_the_title( (int) $r['attachment_id'] ), 'error' => $r['error'], 'attempts' => (int) $r['attempts'] ), $rows );
	}

	/** Pause, resume, cancel or retry. */
	public static function control( int $id, string $action ): array|\WP_Error {
		global $wpdb;
		$job = self::get( $id );
		if ( ! $job ) {
			return new \WP_Error( 'pixelcraft_not_found', __( 'This job does not exist.', 'pixelcraft' ), array( 'status' => 404 ) );
		}
		$q  = Database::table( 'queue' );
		$ok = match ( $action ) {
			'pause'  => 'running' === $job['status'],
			'resume' => 'paused' === $job['status'],
			'cancel' => in_array( $job['status'], array( 'running', 'paused' ), true ),
			'retry'  => $job['failed'] > 0,
			default  => false,
		};
		if ( ! $ok ) {
			return new \WP_Error( 'pixelcraft_bad_state', __( 'This is not possible in the current state of the job.', 'pixelcraft' ), array( 'status' => 409 ) );
		}
		if ( in_array( $action, array( 'resume', 'retry' ), true ) ) {
			$t     = self::types()[ $job['type'] ] ?? null;
			$guard = $t ? call_user_func( $t['guard'] ) : new \WP_Error( 'pixelcraft_bad_job', __( 'This job type is not available.', 'pixelcraft' ), array( 'status' => 409 ) );
			if ( is_wp_error( $guard ) ) {
				return $guard;
			}
		}
		switch ( $action ) {
			case 'pause':
				self::set_status( $id, 'paused' );
				break;
			case 'resume':
				self::set_status( $id, 'running' );
				break;
			case 'cancel':
				$wpdb->delete( $q, array( 'job_id' => $id, 'status' => 'pending' ) );
				self::set_status( $id, 'cancelled' );
				break;
			case 'retry':
				$wpdb->query( $wpdb->prepare( "UPDATE {$q} SET status = 'pending', attempts = 0, error = '' WHERE job_id = %d AND status = 'failed'", $id ) );
				self::set_status( $id, 'running' );
		}
		self::sync( $id );
		if ( in_array( $action, array( 'resume', 'retry' ), true ) ) {
			Background_Process::dispatch();
		}
		return self::get( $id );
	}

	public static function set_status( int $id, string $status, string $message = '' ): void {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$done = in_array( $status, array( 'completed', 'cancelled' ), true );
		$wpdb->update( Database::table( 'jobs' ), array( 'status' => $status, 'message' => mb_substr( $message, 0, 250 ), 'updated_at' => $now, 'finished_at' => $done ? $now : null ), array( 'id' => $id ) );
	}

	/** Counters always come from the queue itself, so they cannot drift. */
	public static function sync( int $id ): void {
		global $wpdb;
		$c = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) total, SUM(status='done') done, SUM(status='failed') failed, SUM(status='skipped') skipped FROM " . Database::table( 'queue' ) . ' WHERE job_id = %d', $id ), ARRAY_A );
		$wpdb->update( Database::table( 'jobs' ), array_map( 'intval', $c ) + array( 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
	}

	/** Claim the next image for this process. */
	public static function claim( int $lease ): ?array {
		global $wpdb;
		$q = Database::table( 'queue' );
		$j = Database::table( 'jobs' );
		for ( $try = 0; $try < 5; $try++ ) {
			$row = $wpdb->get_row( "SELECT q.id, q.job_id, q.attachment_id, q.attempts, j.type FROM {$q} q INNER JOIN {$j} j ON j.id = q.job_id WHERE j.status = 'running' AND q.status = 'pending' ORDER BY (j.source = 'upload') DESC, j.id, q.id LIMIT 1", ARRAY_A );
			if ( ! $row ) {
				return null;
			}
			if ( $wpdb->query( $wpdb->prepare( "UPDATE {$q} SET status = 'processing', attempts = attempts + 1, lease = %d WHERE id = %d AND status = 'pending'", time() + $lease, $row['id'] ) ) ) {
				return array( 'attempts' => (int) $row['attempts'] + 1 ) + array_map( static fn( $v ) => is_numeric( $v ) ? (int) $v : $v, $row );
			}
		}
		return null;
	}

	/** Process one claimed queue item. */
	public static function work( array $item ): void {
		global $wpdb;
		$job  = self::get( $item['job_id'] );
		$type = self::types()[ $item['type'] ] ?? null;
		$gate = $type ? call_user_func( $type['guard'] ) : new \WP_Error( 'pixelcraft_bad_job', __( 'This job type is not available (is PixelCraft Pro active?).', 'pixelcraft' ) );
		if ( is_wp_error( $gate ) ) {
			// Permission or membership ended while the job was running: stop, keep the queue, say why.
			self::finish_item( $item, 'pending', '', 0, true );
			self::set_status( $item['job_id'], 'paused', $gate->get_error_message() );
			return;
		}
		try {
			$r = call_user_func( $type['handler'], $item['attachment_id'], $job );
		} catch ( \Throwable $e ) {
			$r = array( 'status' => 'failed', 'message' => Logger::redact( $e->getMessage() ) );
		}
		$status = match ( $r['status'] ) {
			'optimized', 'converted', 'restored', 'done' => 'done',
			'skipped' => 'skipped',
			'busy'    => $item['attempts'] < self::MAX_ATTEMPTS ? 'pending' : 'failed',
			default   => 'failed',
		};
		self::finish_item( $item, $status, 'done' === $status ? '' : (string) ( $r['message'] ?? '' ), (int) ( $r['saved'] ?? 0 ) );
	}

	private static function finish_item( array $item, string $status, string $error, int $saved, bool $refund = false ): void {
		global $wpdb;
		$data = array( 'status' => $status, 'lease' => 0, 'error' => mb_substr( $error, 0, 250 ) );
		if ( $refund ) {
			$data['attempts'] = max( 0, $item['attempts'] - 1 );
		}
		$wpdb->update( Database::table( 'queue' ), $data, array( 'id' => $item['id'] ) );
		if ( $saved ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'jobs' ) . ' SET saved = saved + %d WHERE id = %d', $saved, $item['job_id'] ) );
		}
		self::sync( $item['job_id'] );
	}

	/** Items whose process died (server restart, crash, timeout) go back into the queue; after three tries they count as failed. */
	public static function recover(): int {
		global $wpdb;
		$q    = Database::table( 'queue' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, job_id, attachment_id, attempts FROM {$q} WHERE status = 'processing' AND lease < %d LIMIT 200", time() ), ARRAY_A );
		foreach ( $rows as $r ) {
			$dead = (int) $r['attempts'] >= self::MAX_ATTEMPTS;
			$msg  = __( 'Processing stopped unexpectedly several times (often a memory or time limit of the server).', 'pixelcraft' );
			$wpdb->update( $q, array( 'status' => $dead ? 'failed' : 'pending', 'lease' => 0, 'error' => $dead ? mb_substr( $msg, 0, 250 ) : '' ), array( 'id' => $r['id'] ) );
			Database::unlock_image( (int) $r['attachment_id'] );
			if ( $dead ) {
				$row = Database::image( (int) $r['attachment_id'] );
				if ( ! $row || 'optimized' !== $row['status'] ) {
					Database::save_image( (int) $r['attachment_id'], array( 'status' => 'failed', 'error' => $msg ) );
				}
				Logger::error( 'crashed', $msg, array( 'attachment_id' => (int) $r['attachment_id'], 'job_id' => (int) $r['job_id'] ) );
			}
			self::sync( (int) $r['job_id'] );
		}
		return count( $rows );
	}

	/** Close jobs that have nothing left to do. */
	public static function close_finished(): void {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT j.id FROM ' . Database::table( 'jobs' ) . " j WHERE j.status = 'running' AND NOT EXISTS (SELECT 1 FROM " . Database::table( 'queue' ) . " q WHERE q.job_id = j.id AND q.status IN ('pending','processing'))" );
		foreach ( $ids as $id ) {
			self::sync( (int) $id );
			self::set_status( (int) $id, 'completed' );
			$job = self::get( (int) $id );
			Logger::add( 'job_completed', $job['label'], array( 'job_id' => (int) $id ) );
			/** Fires when every image of a job was handled. */
			do_action( 'pixelcraft_job_completed', $job );
		}
	}

	public static function has_work(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( 'SELECT 1 FROM ' . Database::table( 'queue' ) . ' q INNER JOIN ' . Database::table( 'jobs' ) . " j ON j.id = q.job_id WHERE j.status = 'running' AND q.status IN ('pending','processing') LIMIT 1" );
	}

	public static function retry_all_failed(): array|\WP_Error {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT attachment_id FROM ' . Database::table( 'images' ) . " WHERE status = 'failed' LIMIT 5000" );
		if ( ! $ids ) {
			return new \WP_Error( 'pixelcraft_nothing', __( 'There are no failed images.', 'pixelcraft' ), array( 'status' => 409 ) );
		}
		$job = self::enqueue( 'optimize', $ids );
		return is_wp_error( $job ) ? $job : self::get( $job );
	}

	/** Finished queue rows are only needed while a job is recent. */
	public static function prune(): void {
		global $wpdb;
		$old = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'jobs' ) . " WHERE status IN ('completed','cancelled') AND finished_at < %s LIMIT 100", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
		foreach ( $old as $id ) {
			$wpdb->delete( Database::table( 'queue' ), array( 'job_id' => (int) $id ) );
		}
	}
}
