<?php
/**
 * SVG upload safety.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/**
 * PixelCraft does not switch SVG uploads on. When another plugin or the site allows them, this removes scripts,
 * event handlers and outside references before the file is stored.
 */
final class Svg_Sanitizer {

	private const TAGS = array( 'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'textpath', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'marker', 'image', 'style', 'filter', 'fegaussianblur', 'feoffset', 'feblend', 'fecolormatrix', 'feflood', 'fecomposite', 'femerge', 'femergenode', 'fedropshadow', 'feturbulence', 'fedisplacementmap', 'femorphology', 'switch', 'view', 'metadata' );

	public static function init(): void {
		add_filter( 'wp_handle_upload_prefilter', array( self::class, 'on_upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( self::class, 'on_upload' ) );
	}

	public static function on_upload( mixed $file ): mixed {
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! preg_match( '/\.svgz?$/i', (string) ( $file['name'] ?? '' ) ) || ! Settings::get( 'sanitize_svg' ) ) {
			return $file;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- PHP's own upload temp file.
		$raw = (string) file_get_contents( $file['tmp_name'] );
		if ( str_starts_with( $raw, "\x1f\x8b" ) ) {
			$raw = (string) gzdecode( $raw, 20 * MB_IN_BYTES );
		}
		$clean = self::clean( $raw );
		if ( false === $clean || false === file_put_contents( $file['tmp_name'], $clean ) ) {
			$file['error'] = __( 'This SVG file could not be checked for safety, so it was not uploaded.', 'pixelcraft' );
		} else {
			$file['size'] = strlen( $clean );
		}
		// phpcs:enable
		return $file;
	}

	public static function clean( string $svg ): string|false {
		if ( '' === trim( $svg ) || preg_match( '/<!(?:ENTITY|DOCTYPE[^>]*\[)/i', $svg ) || ! class_exists( '\DOMDocument' ) ) {
			return false;
		}
		$dom  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$ok   = $dom->loadXML( $svg, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return false;
		}
		self::walk( $dom->documentElement );
		return $dom->saveXML( $dom->documentElement );
	}

	private static function walk( \DOMElement $el ): void {
		foreach ( iterator_to_array( $el->attributes ) as $a ) {
			$n = strtolower( $a->nodeName );
			$v = preg_replace( '/[\x00-\x20]+/', '', strtolower( $a->value ) );
			$link = in_array( $n, array( 'href', 'xlink:href', 'src' ), true );
			if ( str_starts_with( $n, 'on' ) || preg_match( '/(?:javascript|vbscript):|data:(?!image\/(?:png|jpe?g|gif|webp);)/', $v ) || ( $link && ! preg_match( '/^(?:#|data:image\/)/', $v ) ) || ( ! $link && self::bad_css( $v ) ) ) {
				$el->removeAttributeNode( $a );
			}
		}
		foreach ( iterator_to_array( $el->childNodes ) as $c ) {
			if ( $c instanceof \DOMElement ) {
				$tag = strtolower( $c->localName );
				if ( ! in_array( $tag, self::TAGS, true ) || ( 'style' === $tag && self::bad_css( strtolower( $c->textContent ) ) ) ) {
					$el->removeChild( $c );
				} else {
					self::walk( $c );
				}
			} elseif ( ! $c instanceof \DOMText ) {
				$el->removeChild( $c ); // Comments, processing instructions.
			}
		}
	}

	private static function bad_css( string $v ): bool {
		return (bool) preg_match( '/@import|expression\(|behavior:|\\\\|url\(\s*["\']?(?!\s*["\']?(?:#|data:image\/(?:png|jpe?g|gif|webp);))/', $v );
	}
}
