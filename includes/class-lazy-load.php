<?php
/**
 * Native lazy loading.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the browser's own loading="lazy": no script, nothing to load, works without JavaScript.
 * Completes what WordPress already does (theme images, page builders, iframes) and never adds a second lazy loader.
 */
final class Lazy_Load {

	public static function init(): void {
		add_filter( 'pixelcraft_html', array( self::class, 'process' ), 10 );
	}

	/** Another script already lazy-loads this image. */
	public static function managed_elsewhere( string $tag ): bool {
		return (bool) preg_match( '/\sdata-(?:src|srcset|lazy|lazy-src|lazyload|lazy-srcset|original|bg)\s*=|class\s*=\s*["\'][^"\']*\b(?:lazyload|lazyloaded|lazyloading|rocket-lazyload|jetpack-lazy-image|swiper-lazy)\b/i', $tag );
	}

	public static function process( string $html ): string {
		$s = Settings::all();
		if ( ! $s['lazy_enabled'] ) {
			return $html;
		}
		$words    = $s['lazy_exclude'];
		$logo     = $s['lazy_skip_logo'] ? self::stem( (int) get_theme_mod( 'custom_logo' ) ) : '';
		$featured = $s['lazy_skip_featured'] && is_singular() ? self::stem( (int) get_post_thumbnail_id() ) : '';
		/** Byte offsets of tags that must load right away (PixelCraft Pro: image ID, class, selector and above-the-fold rules). */
		$offsets = array_flip( (array) apply_filters( 'pixelcraft_lazy_excluded_offsets', array(), $html ) );
		$omit    = (int) apply_filters( 'pixelcraft_lazy_first_images', wp_omit_loading_attr_threshold() );
		$seen    = 0;

		return Frontend::map_tags(
			$html,
			static function ( $tag, $at, $in_picture, $name ) use ( $s, $words, $logo, $featured, $offsets, $omit, &$seen ) {
				if ( 'iframe' === $name && ! $s['lazy_iframes'] ) {
					return $tag;
				}
				if ( self::managed_elsewhere( $tag ) ) {
					return $tag;
				}
				if ( 'img' === $name ) {
					++$seen;
				}
				$skip = isset( $offsets[ $at ] ) || preg_match( '/\b(?:no-lazy|skip-lazy|data-no-lazy|data-skip-lazy)\b/i', $tag );
				foreach ( $words as $w ) {
					$skip = $skip || false !== stripos( $tag, $w );
				}
				if ( ! $skip && 'img' === $name ) {
					$class = (string) Frontend::attr( $tag, 'class' );
					$skip  = ( $s['lazy_skip_logo'] && ( preg_match( '/(?:^|[\s_-])logo(?:$|[\s_-])/i', $class ) || ( $logo && str_contains( $tag, $logo ) ) ) )
						|| ( $featured && str_contains( $tag, $featured ) && str_contains( $class, 'wp-post-image' ) );
				}
				if ( $skip ) {
					return 'lazy' === strtolower( (string) Frontend::attr( $tag, 'loading' ) ) ? Frontend::remove_attr( $tag, 'loading' ) : $tag;
				}
				if ( null !== Frontend::attr( $tag, 'loading' ) || 'high' === strtolower( (string) Frontend::attr( $tag, 'fetchpriority' ) ) ) {
					return $tag; // WordPress, the theme or another plugin already decided.
				}
				if ( 'img' === $name && $seen <= $omit ) {
					return $tag; // Like WordPress core: the first images are probably visible at once.
				}
				$tag = Frontend::set_attr( $tag, 'loading', 'lazy' );
				return 'img' === $name && null === Frontend::attr( $tag, 'decoding' ) ? Frontend::set_attr( $tag, 'decoding', 'async' ) : $tag;
			}
		);
	}

	/** File name without size suffix and extension, to recognise every size of an attachment. */
	private static function stem( int $id ): string {
		$f = $id ? (string) get_post_meta( $id, '_wp_attached_file', true ) : '';
		return $f ? preg_replace( '/(?:-scaled)?\.\w+$/', '', basename( $f ) ) : '';
	}

	/** Active plugins that can also lazy-load images. */
	public static function conflicts(): array {
		$known = array(
			'a3-lazy-load/a3-lazy-load.php'         => 'a3 Lazy Load',
			'rocket-lazy-load/rocket-lazy-load.php' => 'LazyLoad by WP Rocket',
			'wp-rocket/wp-rocket.php'               => 'WP Rocket',
			'wp-smushit/wp-smush.php'               => 'Smush',
			'wp-smush-pro/wp-smush.php'             => 'Smush Pro',
			'ewww-image-optimizer/ewww-image-optimizer.php' => 'EWWW Image Optimizer',
			'litespeed-cache/litespeed-cache.php'   => 'LiteSpeed Cache',
			'autoptimize/autoptimize.php'           => 'Autoptimize',
			'sg-cachepress/sg-cachepress.php'       => 'SiteGround Optimizer',
			'lazy-load/lazy-load.php'               => 'Lazy Load',
		);
		return array_values( array_intersect_key( $known, array_flip( (array) get_option( 'active_plugins', array() ) ) ) );
	}
}
