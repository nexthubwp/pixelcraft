<?php
/**
 * Front-end HTML pipeline and WebP delivery.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/**
 * Works on the finished page, so theme templates, Gutenberg, Elementor and WooCommerce images are all covered.
 * The output is the same for every visitor (the browser picks the format from a <picture> element), which keeps page caches safe.
 * If anything goes wrong the original HTML is sent.
 */
final class Frontend {

	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 0 );
		add_filter( 'pixelcraft_html', array( self::class, 'pictures' ), 20 );
	}

	public static function start(): void {
		if ( ! self::applies() || ! apply_filters( 'pixelcraft_process_frontend', Settings::get( 'lazy_enabled' ) || self::delivery_formats() ) ) {
			return;
		}
		ob_start( array( self::class, 'process' ) );
	}

	private static function applies(): bool {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() || wp_doing_ajax() || is_customize_preview() || is_embed()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			|| ( function_exists( 'amp_is_request' ) && amp_is_request() ) ) {
			return false;
		}
		// Page builders edit the live page: do not change the HTML they work on.
		foreach ( array( 'elementor-preview', 'fl_builder', 'et_fb', 'ct_builder', 'vc_editable', 'bricks', 'brizy-edit-iframe' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only check.
				return false;
			}
		}
		return true;
	}

	public static function process( string $html ): string {
		if ( strlen( $html ) < 100 || false === stripos( substr( $html, 0, 2000 ), '<html' ) ) {
			return $html;
		}
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'text/html' ) ) {
				return $html;
			}
		}
		try {
			$out = (string) apply_filters( 'pixelcraft_html', $html );
			return '' !== $out ? $out : $html;
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	/* ---------- HTML helpers (also used by PixelCraft Pro) ---------- */

	/**
	 * Run a callback on every <img> and <iframe>, skipping scripts, styles, comments, noscript and templates.
	 *
	 * @param callable $cb fn( string $tag, int $offset, bool $in_picture, string $name ): string
	 */
	public static function map_tags( string $html, callable $cb ): string {
		$re      = '#<!--.*?-->|<(script|style|noscript|textarea|template|title)\b[^>]*>.*?</\1\s*>|<picture\b[^>]*>|</picture\s*>|<(img|iframe)\b(?>[^>"\']+|"[^"]*"|\'[^\']*\')*+>#is';
		$picture = false;
		$out     = preg_replace_callback(
			$re,
			static function ( $m ) use ( $cb, &$picture ) {
				list( $tag, $at ) = $m[0];
				if ( isset( $m[2] ) && -1 !== $m[2][1] ) {
					return $cb( $tag, $at, $picture, strtolower( $m[2][0] ) );
				}
				if ( 0 === stripos( $tag, '<picture' ) ) {
					$picture = true;
				} elseif ( 0 === stripos( $tag, '</picture' ) ) {
					$picture = false;
				}
				return $tag;
			},
			$html,
			-1,
			$n,
			PREG_OFFSET_CAPTURE
		);
		return null === $out ? $html : $out;
	}

	public static function attr( string $tag, string $name ): ?string {
		if ( ! preg_match( '/\s' . preg_quote( $name, '/' ) . '(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?(?=[\s\/>])/i', $tag, $m ) ) {
			return null;
		}
		return html_entity_decode( $m[3] ?? ( ( $m[2] ?? '' ) ?: ( $m[1] ?? '' ) ), ENT_QUOTES );
	}

	public static function set_attr( string $tag, string $name, string $value ): string {
		$tag = self::remove_attr( $tag, $name );
		return preg_replace( '/^<(\w+)/', '<$1 ' . $name . '="' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), esc_attr( $value ) ) . '"', $tag, 1 );
	}

	public static function remove_attr( string $tag, string $name ): string {
		return preg_replace( '/\s' . preg_quote( $name, '/' ) . '(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?(?=[\s\/>])/i', '', $tag ) ?? $tag;
	}

	/** Local file behind an uploads URL, or ''. */
	public static function url_to_path( string $url ): string {
		static $base = null, $dir = '';
		if ( null === $base ) {
			$u    = Filesystem::uploads();
			$base = preg_replace( '#^https?:#i', '', $u['url'] );
			$dir  = $u['dir'];
		}
		$url = preg_replace( '/[?#].*$/', '', trim( $url ) );
		$url = preg_replace( '#^https?:#i', '', $url );
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			$url = preg_replace( '#^(//[^/]+).*$#', '$1', $base ) . $url;
		}
		if ( ! str_starts_with( $url, $base . '/' ) ) {
			return '';
		}
		$rel = rawurldecode( substr( $url, strlen( $base ) ) );
		return str_contains( $rel, '..' ) || str_contains( $rel, "\0" ) ? '' : $dir . $rel;
	}

	/* ---------- delivery ---------- */

	/** Formats to offer, best first. @return array<string,string> extension => MIME type */
	public static function delivery_formats(): array {
		$f = Settings::get( 'webp_enabled' ) && Settings::get( 'webp_delivery' ) ? array( 'webp' => 'image/webp' ) : array();
		return (array) apply_filters( 'pixelcraft_delivery_formats', $f );
	}

	private static function copy_url( string $url, string $ext ): string {
		static $seen = array();
		$k           = $ext . $url;
		if ( ! isset( $seen[ $k ] ) ) {
			$path       = preg_match( '/\.(jpe?g|png)(?:[?#]|$)/i', $url ) ? self::url_to_path( $url ) : '';
			$seen[ $k ] = $path && is_file( $path . '.' . $ext ) ? preg_replace( '/(\.(?:jpe?g|png))(?=[?#]|$)/i', '$1.' . $ext, $url, 1 ) : '';
		}
		return $seen[ $k ];
	}

	public static function pictures( string $html ): string {
		$formats = self::delivery_formats();
		if ( ! $formats ) {
			return $html;
		}
		return self::map_tags(
			$html,
			static function ( $tag, $at, $in_picture, $name ) use ( $formats ) {
				if ( 'img' !== $name || $in_picture || str_contains( $tag, 'pixelcraft-skip' ) ) {
					return $tag;
				}
				$src = self::attr( $tag, 'src' );
				if ( ! $src || str_starts_with( $src, 'data:' ) || Lazy_Load::managed_elsewhere( $tag ) ) {
					return $tag;
				}
				$srcset = (string) self::attr( $tag, 'srcset' );
				$sizes  = self::attr( $tag, 'sizes' );
				$out    = '';
				foreach ( $formats as $ext => $mime ) {
					$set = self::source_set( $src, $srcset, $ext );
					if ( '' !== $set ) {
						$out .= '<source type="' . esc_attr( $mime ) . '" srcset="' . esc_attr( $set ) . '"' . ( $sizes && $srcset ? ' sizes="' . esc_attr( $sizes ) . '"' : '' ) . '>';
					}
				}
				// display:contents keeps the layout as if the <picture> was not there.
				return $out ? '<picture class="pixelcraft-picture" style="display:contents">' . $out . $tag . '</picture>' : $tag;
			}
		);
	}

	private static function source_set( string $src, string $srcset, string $ext ): string {
		if ( '' === $srcset ) {
			return self::set_url( self::copy_url( $src, $ext ) );
		}
		$any = false;
		$out = array();
		foreach ( preg_split( '/,\s+/', trim( $srcset ) ) as $c ) {
			$p = preg_split( '/\s+/', trim( $c ), 2 );
			$n = self::copy_url( $p[0], $ext );
			$any = $any || '' !== $n;
			// A size without a smaller copy stays in the list as the original, so no resolution is lost.
			$out[] = self::set_url( '' !== $n ? $n : $p[0] ) . ( isset( $p[1] ) ? ' ' . $p[1] : '' );
		}
		return $any ? implode( ', ', $out ) : '';
	}

	/** Spaces and commas have a meaning in srcset. */
	private static function set_url( string $url ): string {
		return str_replace( array( ' ', ',' ), array( '%20', '%2C' ), $url );
	}
}
