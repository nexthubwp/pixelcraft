<?php
/**
 * Dashboard page.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Menu, scripts (only on PixelCraft's own page) and first-run data for the React app. */
final class Admin {

	public const SLUG = 'pixelcraft';

	private static string $hook = '';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_filter( 'script_loader_tag', array( self::class, 'module_tag' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( PIXELCRAFT_FILE ), array( self::class, 'links' ) );
		add_action( 'in_admin_header', array( self::class, 'quiet' ), 1 );
	}

	public static function url( string $page = '' ): string {
		return admin_url( 'admin.php?page=' . self::SLUG ) . ( $page ? '#/' . $page : '' );
	}

	public static function docs_url(): string {
		return (string) apply_filters( 'pixelcraft_docs_url', PIXELCRAFT_URL . 'docs/guide.html' );
	}

	public static function menu(): void {
		$icon       = 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( PIXELCRAFT_DIR . 'assets/menu-icon.svg' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- menu icon.
		self::$hook = (string) add_menu_page( 'PixelCraft', 'PixelCraft', Plugin::capability(), self::SLUG, array( self::class, 'page' ), $icon, 81 );
	}

	public static function is_page(): bool {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $s && '' !== self::$hook && self::$hook === $s->id;
	}

	/** Our page has its own sidebar, so the WordPress menu is folded there (the user's own choice is not changed). */
	public static function body_class( string $c ): string {
		return self::is_page() ? $c . ' folded pixelcraft-page ' : $c;
	}

	/** Notices of other plugins would break the full-height layout. */
	public static function quiet(): void {
		if ( self::is_page() ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}

	public static function assets( string $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'pixelcraft-app', PIXELCRAFT_URL . 'dist/app.css', array(), PIXELCRAFT_VERSION );
		wp_enqueue_script( 'pixelcraft-app', PIXELCRAFT_URL . 'dist/app.js', array(), PIXELCRAFT_VERSION, true );
		$user = wp_get_current_user();
		$data = array(
			'rest'     => esc_url_raw( rest_url() ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'version'  => PIXELCRAFT_VERSION,
			'assets'   => PIXELCRAFT_URL . 'assets/',
			'docs'     => self::docs_url(),
			'site'     => wp_parse_url( home_url(), PHP_URL_HOST ),
			'user'     => $user->display_name,
			'settings' => Settings::all(),
			'lossless' => array( 'imagick' => Image_Engine::has_imagick() ),
			'upgrade'  => esc_url_raw( (string) apply_filters( 'pixelcraft_upgrade_url', 'https://nexthubwp.com' ) ),
			'pro'      => null,
		);
		/** PixelCraft Pro adds its (non-secret) state here. */
		$data = apply_filters( 'pixelcraft_app_data', $data );
		wp_add_inline_script( 'pixelcraft-app', 'window.pixelcraftData = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		/** PixelCraft Pro enqueues its bundle here. */
		do_action( 'pixelcraft_enqueue_app' );
	}

	public static function module_tag( string $tag, string $handle, string $src ): string {
		return in_array( $handle, array( 'pixelcraft-app', 'pixelcraft-pro-app' ), true ) ? str_replace( ' src=', ' type="module" src=', preg_replace( '/ type=(["\'])text\/javascript\1/', '', $tag ) ) : $tag;
	}

	public static function links( array $l ): array {
		array_unshift( $l, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Dashboard', 'pixelcraft' ) . '</a>' );
		return $l;
	}

	public static function page(): void {
		echo '<div id="pixelcraft-root"><noscript>' . esc_html__( 'The PixelCraft dashboard needs JavaScript.', 'pixelcraft' ) . '</noscript></div>';
	}
}
