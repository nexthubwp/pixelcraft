<?php
/**
 * Native media library integration.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** List view column and bulk actions, grid view details panel. */
final class Media_Library {

	public static function init(): void {
		add_filter( 'manage_media_columns', array( self::class, 'column' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'cell' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( self::class, 'field' ), 20, 2 );
		add_filter( 'bulk_actions-upload', array( self::class, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( self::class, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'bulk_notice' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_enqueue_media', array( self::class, 'enqueue' ) );
		add_action( 'wp_ajax_pixelcraft_panel', array( self::class, 'ajax_panel' ) );
	}

	public static function assets( string $hook ): void {
		if ( 'upload.php' === $hook || ( 'post.php' === $hook && 'attachment' === get_post_type() ) ) {
			self::enqueue();
		}
	}

	public static function enqueue(): void {
		if ( ! is_admin() || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_style( 'pixelcraft-media', PIXELCRAFT_URL . 'assets/media-library.css', array(), PIXELCRAFT_VERSION );
		wp_enqueue_script( 'pixelcraft-media', PIXELCRAFT_URL . 'assets/media-library.js', array( 'wp-api-fetch' ), PIXELCRAFT_VERSION, true );
		wp_localize_script(
			'pixelcraft-media',
			'pixelcraftMedia',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pixelcraft_panel' ),
				'working' => __( 'Working…', 'pixelcraft' ),
				'error'   => __( 'Something went wrong. Please try again.', 'pixelcraft' ),
			)
		);
	}

	public static function column( array $cols ): array {
		$cols['pixelcraft'] = 'PixelCraft';
		return $cols;
	}

	public static function cell( string $col, int $id ): void {
		if ( 'pixelcraft' === $col ) {
			echo self::panel( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in panel().
		}
	}

	public static function field( array $fields, \WP_Post $post ): array {
		$html = self::panel( $post->ID );
		if ( $html ) {
			$fields['pixelcraft'] = array( 'label' => 'PixelCraft', 'input' => 'html', 'html' => $html, 'show_in_edit' => true );
		}
		return $fields;
	}

	/** Fresh panel after an action. */
	public static function ajax_panel(): void {
		check_ajax_referer( 'pixelcraft_panel' );
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		echo self::panel( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in panel().
		wp_die();
	}

	private static function panel( int $id ): string {
		$i = Rest_Api::image( $id );
		if ( ! $i ) {
			return '';
		}
		$labels = array(
			'optimized'  => __( 'Optimized', 'pixelcraft' ),
			'pending'    => __( 'Not optimized', 'pixelcraft' ),
			'failed'     => __( 'Failed', 'pixelcraft' ),
			'skipped'    => __( 'Skipped', 'pixelcraft' ),
		);
		$h  = '<div class="pixelcraft-panel" data-id="' . esc_attr( (string) $id ) . '">';
		$h .= '<span class="pixelcraft-badge is-' . esc_attr( $i['status'] ) . '">' . esc_html( $labels[ $i['status'] ] ?? $i['status'] ) . '</span>';
		if ( 'optimized' === $i['status'] ) {
			$h .= '<div class="pixelcraft-sizes">' . esc_html( size_format( $i['original_size'], 1 ) ) . ' → <strong>' . esc_html( size_format( $i['optimized_size'], 1 ) ) . '</strong></div>';
			/* translators: 1: size, 2: percentage. */
			$h .= '<div class="pixelcraft-muted">' . esc_html( sprintf( __( 'Saved %1$s (%2$s%%)', 'pixelcraft' ), size_format( $i['saved'], 1 ), number_format_i18n( $i['ratio'], 1 ) ) ) . '</div>';
		} else {
			$h .= '<div class="pixelcraft-muted">' . esc_html( size_format( $i['original_size'], 1 ) ) . '</div>';
		}
		$copies = array_filter( array( 'converted' === $i['webp'] ? 'WebP' : '', 'converted' === $i['avif'] ? 'AVIF' : '' ) );
		if ( $copies ) {
			$h .= '<div class="pixelcraft-muted">' . esc_html( implode( ' + ', $copies ) ) . ' ✓</div>';
		}
		if ( $i['message'] && 'optimized' !== $i['status'] ) {
			$h .= '<div class="pixelcraft-message">' . esc_html( $i['message'] ) . '</div>';
		}
		if ( current_user_can( 'edit_post', $id ) ) {
			$btn   = static fn( string $path, string $label, string $confirm = '' ) => '<button type="button" class="button button-small" data-pixelcraft="' . esc_attr( $path ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
			$items = array();
			if ( 'optimized' !== $i['status'] ) {
				$items[] = $btn( '/pixelcraft/v1/images/' . $id . '/optimize', 'failed' === $i['status'] ? __( 'Retry', 'pixelcraft' ) : __( 'Optimize', 'pixelcraft' ) );
			}
			if ( 'converted' !== $i['webp'] && Settings::get( 'webp_enabled' ) && in_array( $i['mime'], array( 'image/jpeg', 'image/png' ), true ) && Image_Engine::supports( 'image/webp' ) ) {
				$items[] = $btn( '/pixelcraft/v1/images/' . $id . '/webp', __( 'Convert to WebP', 'pixelcraft' ) );
			}
			/** PixelCraft Pro adds AVIF and Restore buttons. Every entry is escaped HTML made with $btn. */
			$items = (array) apply_filters( 'pixelcraft_media_actions', $items, $i, $btn );
			$h    .= '<div class="pixelcraft-actions">' . implode( '', $items ) . '</div>';
		}
		return $h . '<div class="pixelcraft-result" role="status"></div></div>';
	}

	public static function bulk_actions( array $a ): array {
		if ( current_user_can( Plugin::capability() ) ) {
			$a['pixelcraft_optimize'] = __( 'Optimize with PixelCraft', 'pixelcraft' );
			$a['pixelcraft_webp']     = __( 'Convert to WebP', 'pixelcraft' );
		}
		return $a;
	}

	/** WordPress has already checked the nonce of the list form. */
	public static function handle_bulk( string $url, string $action, array $ids ): string {
		$type = array( 'pixelcraft_optimize' => 'optimize', 'pixelcraft_webp' => 'webp' )[ $action ] ?? '';
		if ( ! $type || ! current_user_can( Plugin::capability() ) ) {
			return $url;
		}
		$ids = array_filter( array_map( 'absint', $ids ), static fn( $id ) => in_array( get_post_mime_type( $id ), Database::MIMES, true ) );
		$r   = Bulk_Optimizer::enqueue( $type, $ids );
		return is_wp_error( $r ) ? add_query_arg( 'pixelcraft_error', $r->get_error_code(), $url ) : add_query_arg( 'pixelcraft_queued', count( $ids ), $url );
	}

	public static function bulk_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- only shows a message.
		if ( isset( $_GET['pixelcraft_queued'] ) ) {
			$n = absint( $_GET['pixelcraft_queued'] );
			/* translators: %s: number of images. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%s image was added to the PixelCraft queue.', '%s images were added to the PixelCraft queue.', $n, 'pixelcraft' ), number_format_i18n( $n ) ) ) . ' <a href="' . esc_url( Admin::url( 'bulk' ) ) . '">' . esc_html__( 'View progress', 'pixelcraft' ) . '</a></p></div>';
		} elseif ( isset( $_GET['pixelcraft_error'] ) ) {
			$msg = 'pixelcraft_consent_required' === $_GET['pixelcraft_error'] ? __( 'Allow PixelCraft to replace your image files first.', 'pixelcraft' ) : __( 'The images could not be queued.', 'pixelcraft' );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . ' <a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Open PixelCraft', 'pixelcraft' ) . '</a></p></div>';
		}
		// phpcs:enable
	}
}
