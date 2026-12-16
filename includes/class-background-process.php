<?php
/**
 * Background worker.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/**
 * Works through the queue in short, separate requests:
 *  1. a signed request the site sends to itself (fast, normal case),
 *  2. WP-Cron once a minute (restarts work after a crash or restart),
 *  3. small batches while the dashboard is open (hosts that block both).
 * A lock in the database makes sure only one of them runs at a time.
 */
final class Background_Process {

	private const CRON   = 'pixelcraft_worker';
	private const DAILY  = 'pixelcraft_daily';
	private const ACTION = 'pixelcraft_worker';

	private static ?array $current = null;

	public static function init(): void {
		add_filter( 'cron_schedules', array( self::class, 'interval' ) ); // phpcs:ignore WordPress.WP.CronInterval -- one minute, only a light "is there work?" query.
		add_action( self::CRON, array( self::class, 'cron' ) );
		add_action( self::DAILY, array( self::class, 'daily' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( self::class, 'request' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( self::class, 'request' ) );
		add_action( 'admin_init', array( self::class, 'schedule' ) );
	}

	public static function interval( array $s ): array {
		$s['pixelcraft_minute'] = array( 'interval' => MINUTE_IN_SECONDS, 'display' => __( 'Every minute (PixelCraft)', 'pixelcraft' ) );
		return $s;
	}

	public static function schedule(): void {
		add_filter( 'cron_schedules', array( self::class, 'interval' ) ); // phpcs:ignore WordPress.WP.CronInterval
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 60, 'pixelcraft_minute', self::CRON );
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::DAILY );
	}

	private static function token( int $time ): string {
		return hash_hmac( 'sha256', 'pixelcraft-worker|' . get_current_blog_id() . '|' . $time, wp_salt( 'nonce' ) );
	}

	private static function post( array $extra = array(), bool $wait = false ): array|\WP_Error {
		$t = time();
		return wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => $wait ? 10 : 0.5,
				'blocking'  => $wait,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // Same setting WordPress uses for requests to itself.
				'body'      => array( 'action' => self::ACTION, 't' => $t, 'k' => self::token( $t ) ) + $extra,
			)
		);
	}

	/** Start the worker in a separate request. */
	public static function dispatch(): void {
		if ( Settings::get( 'background' ) && ! Database::lock_held( 'worker' ) ) {
			self::post();
		}
	}

	/** Signed entry point. The token is valid for two minutes and only this site can create it. */
	public static function request(): void {
		$t = absint( $_POST['t'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- authenticated with an HMAC token.
		$k = sanitize_text_field( wp_unslash( $_POST['k'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( abs( time() - $t ) > 120 || ! hash_equals( self::token( $t ), $k ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		if ( ! empty( $_POST['ping'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_die( 'pixelcraft-ok', '', array( 'response' => 200 ) );
		}
		ignore_user_abort( true );
		if ( self::run() && Settings::get( 'background' ) ) {
			self::post();
		}
		wp_die( '', '', array( 'response' => 200 ) );
	}

	public static function cron(): void {
		update_option( 'pixelcraft_cron_seen', time(), false );
		Bulk_Optimizer::recover();
		if ( Settings::get( 'background' ) && Bulk_Optimizer::has_work() && self::run() ) {
			self::post();
		}
	}

	public static function daily(): void {
		Logger::prune();
		Filesystem::clean_temp();
		Bulk_Optimizer::prune();
	}

	/**
	 * Process images until the time, memory or batch limit is reached.
	 *
	 * @param int $max     Images at most (0 = the batch size from Settings, repeated until time runs out).
	 * @param int $seconds Time limit (0 = from Settings).
	 * @return bool true when there is more to do
	 */
	public static function run( int $max = 0, int $seconds = 0 ): bool {
		$lease = 180;
		$lock  = Database::acquire_lock( 'worker', $lease );
		if ( ! $lock ) {
			return false;
		}
		register_shutdown_function( array( self::class, 'on_shutdown' ) );
		$limit = $seconds ?: (int) Settings::get( 'time_limit' );
		$php   = (int) ini_get( 'max_execution_time' );
		if ( $php > 0 ) {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions -- may be disabled by the host.
				$php = (int) ini_get( 'max_execution_time' );
			}
			$limit = min( $limit, max( 3, (int) ( $php * 0.6 ) ) );
		}
		$start = microtime( true );
		$n     = 0;
		$batch = (int) Settings::get( 'batch_size' );
		wp_raise_memory_limit( 'image' );
		$mem = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		try {
			Bulk_Optimizer::recover();
			while ( true ) {
				if ( ! Database::extend_lock( 'worker', $lock, $lease ) ) {
					return false; // Someone else took over.
				}
				$item = Bulk_Optimizer::claim( $lease );
				if ( ! $item ) {
					break;
				}
				self::$current = $item;
				Bulk_Optimizer::work( $item );
				self::$current = null;
				++$n;
				update_option( 'pixelcraft_worker_seen', time(), false );
				if ( 0 === $n % $batch ) {
					// End of a batch: free caches that grow with every image.
					wp_cache_flush_runtime();
					gc_collect_cycles();
				}
				if ( ( $max && $n >= $max ) || microtime( true ) - $start >= $limit || ( $mem > 0 && memory_get_usage( true ) > $mem * 0.8 ) ) {
					break;
				}
			}
			Bulk_Optimizer::close_finished();
		} finally {
			Database::release_lock( 'worker', $lock );
		}
		return Bulk_Optimizer::has_work();
	}

	/** A fatal error (e.g. out of memory) ended the request in the middle of an image: free its lease right away so the next run can go on. */
	public static function on_shutdown(): void {
		if ( ! self::$current ) {
			return;
		}
		global $wpdb;
		$wpdb->update( Database::table( 'queue' ), array( 'lease' => 1 ), array( 'id' => self::$current['id'], 'status' => 'processing' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name = 'pixelcraft_lock_worker'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Called while the dashboard is open. Helps only when the background worker is not getting through. */
	public static function assist(): void {
		if ( ! Bulk_Optimizer::has_work() || Database::lock_held( 'worker' ) ) {
			return;
		}
		$seen = (int) get_option( 'pixelcraft_worker_seen', 0 );
		if ( ! Settings::get( 'background' ) || time() - $seen > 15 ) {
			self::run( 0, 4 );
		}
		self::dispatch();
	}

	/** Can this site reach itself? Tested for real, cached for an hour. @return array{ok:bool,message:string,cron:int,disabled_cron:bool,enabled:bool} */
	public static function status( bool $fresh = false ): array {
		$r = $fresh ? false : get_transient( 'pixelcraft_loopback' );
		if ( ! is_array( $r ) ) {
			$res = self::post( array( 'ping' => 1 ), true );
			$ok  = ! is_wp_error( $res ) && str_contains( wp_remote_retrieve_body( $res ), 'pixelcraft-ok' );
			$r   = array(
				'ok'      => $ok,
				'message' => $ok ? '' : ( is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $res ) ),
			);
			set_transient( 'pixelcraft_loopback', $r, HOUR_IN_SECONDS );
		}
		return $r + array(
			'cron'          => (int) get_option( 'pixelcraft_cron_seen', 0 ),
			'disabled_cron' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'enabled'       => (bool) Settings::get( 'background' ),
		);
	}
}
