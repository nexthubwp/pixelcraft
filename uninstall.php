<?php
/**
 * Uninstall: your images always stay. Settings and history go only when "Delete data on uninstall" is on.
 *
 * @package PixelCraft
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Clean one site. */
function pixelcraft_uninstall_site(): void {
	global $wpdb;
	foreach ( array( 'pixelcraft_worker', 'pixelcraft_daily' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	$s = get_option( 'pixelcraft_settings' );
	if ( empty( $s['delete_data'] ) ) {
		return;
	}
	// WebP copies were made by this plugin: delete exactly those that are on record, never anything else.
	$base = wp_get_upload_dir()['basedir'];
	$t    = $wpdb->prefix . 'pixelcraft_images';
	$last = 0;
	// phpcs:disable WordPress.DB, WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id, files FROM {$t} WHERE attachment_id > %d ORDER BY attachment_id LIMIT 200", $last ) );
		foreach ( (array) $rows as $r ) {
			$last = (int) $r->attachment_id;
			$main = get_attached_file( $last );
			foreach ( array_keys( (array) json_decode( (string) $r->files, true ) ) as $name ) {
				$p = realpath( dirname( (string) $main ) . '/' . basename( (string) $name ) . '.webp' );
				if ( $p && str_starts_with( wp_normalize_path( $p ), wp_normalize_path( (string) realpath( $base ) ) . '/' ) ) {
					@unlink( $p );
				}
			}
		}
	} while ( $rows );
	foreach ( array( 'images', 'jobs', 'queue', 'daily', 'log' ) as $n ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pixelcraft_{$n}" );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'pixelcraft\\_lock\\_%'" );
	$tmp = $base . '/pixelcraft-temp';
	if ( is_dir( $tmp ) ) {
		foreach ( (array) scandir( $tmp ) as $f ) {
			if ( is_file( $tmp . '/' . $f ) ) {
				@unlink( $tmp . '/' . $f );
			}
		}
		@rmdir( $tmp );
	}
	// phpcs:enable
	foreach ( array( 'pixelcraft_settings', 'pixelcraft_db_version', 'pixelcraft_cron_seen', 'pixelcraft_worker_seen' ) as $o ) {
		delete_option( $o );
	}
	foreach ( array( 'pixelcraft_loopback', 'pixelcraft_write_webp', 'pixelcraft_write_avif' ) as $k ) {
		delete_transient( $k );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $pixelcraft_site ) {
		switch_to_blog( $pixelcraft_site );
		pixelcraft_uninstall_site();
		restore_current_blog();
	}
} else {
	pixelcraft_uninstall_site();
}
