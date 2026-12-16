<?php
/**
 * REST API for the dashboard and the media library.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- custom tables; names come from Database::table(), values are prepared.

/** Namespace pixelcraft/v1. WordPress checks the REST nonce; every route has its own permission check. */
final class Rest_Api {

	public const NS = 'pixelcraft/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function can_manage(): bool {
		return current_user_can( Plugin::capability() );
	}

	/** Single images: whoever may edit this image. */
	public static function can_edit_image( \WP_REST_Request $r ): bool {
		return current_user_can( 'upload_files' ) && current_user_can( 'edit_post', (int) $r['id'] );
	}

	public static function routes(): void {
		$admin = array( self::class, 'can_manage' );
		$image = array( self::class, 'can_edit_image' );
		$int   = array( 'type' => 'integer', 'minimum' => 0, 'sanitize_callback' => 'absint' );
		$route = static function ( string $path, string $method, callable $cb, callable $perm, array $args = array() ) {
			register_rest_route( self::NS, $path, array( 'methods' => $method, 'callback' => $cb, 'permission_callback' => $perm, 'args' => $args ) );
		};

		$route( '/overview', 'GET', array( self::class, 'overview' ), $admin, array( 'days' => array( 'type' => 'integer', 'enum' => array( 7, 30, 90 ), 'default' => 30 ) ) );
		$route(
			'/images',
			'GET',
			array( self::class, 'images' ),
			$admin,
			array(
				'page'     => array( 'default' => 1 ) + $int,
				'per_page' => array( 'default' => 24, 'maximum' => 100 ) + $int,
				'status'   => array( 'type' => 'string', 'enum' => array( '', 'optimized', 'pending', 'failed', 'skipped' ), 'default' => '' ),
				'search'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
				'orderby'  => array( 'type' => 'string', 'enum' => array( 'date', 'saved', 'optimized' ), 'default' => 'date' ),
			)
		);
		$route( '/images/(?P<id>\d+)', 'GET', static fn( $r ) => self::image( (int) $r['id'], true ) ?? self::not_found(), $image );
		$route( '/images/(?P<id>\d+)/optimize', 'POST', array( self::class, 'optimize' ), $image );
		$route( '/images/(?P<id>\d+)/webp', 'POST', static fn( $r ) => self::converted( (int) $r['id'], 'webp' ), $image );
		$route( '/settings', 'GET', static fn() => Settings::all(), $admin );
		$route( '/settings', 'POST', static fn( $r ) => Settings::update( (array) $r->get_json_params() ), $admin );
		$route( '/jobs/current', 'GET', array( self::class, 'jobs_current' ), $admin );
		$route( '/jobs', 'GET', static fn( $r ) => Bulk_Optimizer::history( (int) $r['page'] ), $admin, array( 'page' => array( 'default' => 1 ) + $int ) );
		$route( '/jobs', 'POST', static fn( $r ) => Bulk_Optimizer::start( (string) $r['type'] ), $admin, array( 'type' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key' ) ) );
		$route( '/jobs/(?P<id>\d+)/failures', 'GET', static fn( $r ) => Bulk_Optimizer::failures( (int) $r['id'] ), $admin );
		$route( '/jobs/(?P<id>\d+)/(?P<do>pause|resume|cancel|retry)', 'POST', static fn( $r ) => Bulk_Optimizer::control( (int) $r['id'], (string) $r['do'] ), $admin );
		$route( '/system', 'GET', static fn( $r ) => System_Status::report( (bool) $r['fresh'] ), $admin, array( 'fresh' => array( 'type' => 'boolean', 'default' => false ) ) );
		$route( '/notices', 'GET', static fn() => System_Status::notices(), $admin );
		$route( '/tools/scan', 'POST', static fn( $r ) => Tools::scan( (int) $r['cursor'] ), $admin, array( 'cursor' => array( 'default' => 0 ) + $int ) );
		$route( '/tools/rebuild', 'POST', static fn( $r ) => Tools::rebuild( (int) $r['cursor'] ), $admin, array( 'cursor' => array( 'default' => 0 ) + $int ) );
		$route( '/tools/retry-failed', 'POST', static fn() => Bulk_Optimizer::retry_all_failed(), $admin );
		$route( '/tools/clean-temp', 'POST', static fn() => Filesystem::clean_temp( 10 * MINUTE_IN_SECONDS ), $admin );
		$route( '/logs', 'GET', static fn( $r ) => Logger::query( $r->get_params() ), $admin );
		$route( '/logs', 'DELETE', static fn() => array( 'deleted' => Logger::prune( 0 ) ), $admin );
	}

	private static function not_found(): \WP_Error {
		return new \WP_Error( 'pixelcraft_not_found', __( 'This image does not exist.', 'pixelcraft' ), array( 'status' => 404 ) );
	}

	public static function overview( \WP_REST_Request $r ): array {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT i.attachment_id FROM ' . Database::table( 'images' ) . " i INNER JOIN {$wpdb->posts} p ON p.ID = i.attachment_id WHERE i.status = 'optimized' ORDER BY i.optimized_at DESC LIMIT 6" );
		return array(
			'stats'    => Database::stats(),
			'activity' => Database::daily( (int) $r['days'] ),
			'recent'   => array_values( array_filter( array_map( static fn( $id ) => self::image( (int) $id ), $ids ) ) ),
			'consent'  => Plugin::may_replace_files(),
			'backups'  => Plugin::backups_active(),
		);
	}

	public static function jobs_current(): array {
		Background_Process::assist();
		$cur           = Bulk_Optimizer::current();
		$cur['counts'] = array_map( array( Bulk_Optimizer::class, 'count' ), array_combine( array_keys( Bulk_Optimizer::types() ), array_keys( Bulk_Optimizer::types() ) ) );
		$cur['stats']  = Database::stats();
		return $cur;
	}

	/** One image as the dashboard shows it. */
	public static function image( int $id, bool $detail = false ): ?array {
		$p = get_post( $id );
		if ( ! $p || 'attachment' !== $p->post_type || ! in_array( $p->post_mime_type, Database::MIMES, true ) ) {
			return null;
		}
		$row  = Database::image( $id );
		$meta = wp_get_attachment_metadata( $id );
		$has  = $row && (int) $row['original_size'] > 0;
		$size = $has ? (int) $row['original_size'] : 0;
		if ( ! $has ) {
			foreach ( Image_Optimizer::files( $id ) as $f ) {
				$size += (int) filesize( $f['path'] );
			}
		}
		$out = array(
			'id'             => $id,
			'title'          => html_entity_decode( get_the_title( $id ), ENT_QUOTES ),
			'filename'       => basename( (string) get_attached_file( $id ) ),
			'thumb'          => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			'edit'           => admin_url( 'upload.php?item=' . $id ),
			'mime'           => $p->post_mime_type,
			'width'          => (int) ( $meta['width'] ?? 0 ),
			'height'         => (int) ( $meta['height'] ?? 0 ),
			'date'           => mysql_to_rfc3339( $p->post_date_gmt ) . 'Z',
			'status'         => $row['status'] ?? 'pending',
			'original_size'  => $size,
			'optimized_size' => $has ? (int) $row['optimized_size'] : $size,
			'saved'          => $has ? (int) $row['saved'] : 0,
			'ratio'          => $has ? (float) $row['ratio'] : 0.0,
			'mode'           => $row['mode'] ?? '',
			'webp'           => $row['webp_status'] ?? '',
			'webp_size'      => (int) ( $row['webp_size'] ?? 0 ),
			'avif'           => $row['avif_status'] ?? '',
			'avif_size'      => (int) ( $row['avif_size'] ?? 0 ),
			'backup'         => ! empty( $row['backup_path'] ),
			'message'        => (string) ( $row['error'] ?? '' ),
			'optimized_at'   => ! empty( $row['optimized_at'] ) ? mysql_to_rfc3339( $row['optimized_at'] ) . 'Z' : null,
		);
		if ( $detail ) {
			$out['files'] = array();
			foreach ( $row['files'] ?? array() as $name => $f ) {
				$out['files'][] = array( 'name' => $name, 'size' => $f['size'] ?? '', 'before' => (int) ( $f['before'] ?? 0 ), 'after' => (int) ( $f['after'] ?? 0 ), 'webp' => $f['webp'] ?? null, 'avif' => $f['avif'] ?? null );
			}
		}
		return $out;
	}

	public static function images( \WP_REST_Request $r ): array {
		global $wpdb;
		$t     = Database::table( 'images' );
		$where = "p.post_type = 'attachment' AND p.post_mime_type IN (" . Database::mime_sql() . ')';
		$vals  = array();
		if ( 'pending' === $r['status'] ) {
			$where .= " AND (i.status IS NULL OR i.status = 'pending')";
		} elseif ( $r['status'] ) {
			$where .= ' AND i.status = %s';
			$vals[] = $r['status'];
		}
		if ( '' !== $r['search'] ) {
			$like   = '%' . $wpdb->esc_like( $r['search'] ) . '%';
			$where .= ' AND (p.post_title LIKE %s OR p.guid LIKE %s)';
			array_push( $vals, $like, $like );
		}
		$order = array( 'date' => 'p.post_date DESC, p.ID DESC', 'saved' => 'i.saved DESC, p.ID DESC', 'optimized' => 'i.optimized_at DESC, p.ID DESC' )[ $r['orderby'] ];
		$from  = "FROM {$wpdb->posts} p LEFT JOIN {$t} i ON i.attachment_id = p.ID WHERE {$where}";
		$per   = max( 1, (int) $r['per_page'] );
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) {$from}", $vals ) : "SELECT COUNT(*) {$from}" );
		array_push( $vals, $per, ( max( 1, (int) $r['page'] ) - 1 ) * $per );
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT p.ID {$from} ORDER BY {$order} LIMIT %d OFFSET %d", $vals ) ) );
		_prime_post_caches( $ids, false, true );
		return array( 'items' => array_values( array_filter( array_map( static fn( $id ) => self::image( $id ), $ids ) ) ), 'total' => $total, 'pages' => (int) ceil( $total / $per ) );
	}

	public static function optimize( \WP_REST_Request $r ): array|\WP_Error {
		$id = (int) $r['id'];
		if ( ! Plugin::may_replace_files() ) {
			return new \WP_Error( 'pixelcraft_consent_required', __( 'Allow PixelCraft to replace your image files first (PixelCraft → Overview).', 'pixelcraft' ), array( 'status' => 409 ) );
		}
		return self::respond( $id, Image_Optimizer::optimize( $id ) );
	}

	public static function converted( int $id, string $format ): array|\WP_Error {
		return self::respond( $id, Image_Converter::convert( $id, $format ) );
	}

	/** Turn a result into an answer: real failures are HTTP errors, never a fake success. */
	public static function respond( int $id, array $r ): array|\WP_Error {
		if ( in_array( $r['status'], array( 'failed', 'blocked', 'busy' ), true ) ) {
			return new \WP_Error( 'pixelcraft_' . $r['status'], $r['message'], array( 'status' => 'busy' === $r['status'] ? 409 : 422 ) );
		}
		return array( 'result' => array_intersect_key( $r, array_flip( array( 'status', 'message', 'before', 'after', 'saved' ) ) ), 'image' => self::image( $id, true ) );
	}
}
