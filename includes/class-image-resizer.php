<?php
/**
 * Maximum dimensions for oversized images.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Decides whether an image is too large and what size it should become. */
final class Image_Resizer {

	/** @return array{width:int,height:int,crop:bool,sharpen:bool}|null Null when the image stays as it is. */
	public static function target( int $id, array $info ): ?array {
		$s      = Settings::all();
		$target = null;
		if ( $s['resize_enabled'] && ( $s['resize_width'] || $s['resize_height'] ) ) {
			$target = array(
				'width'      => $s['resize_width'],
				'height'     => $s['resize_height'],
				'crop'       => false,
				'sharpen'    => false,
				'skip_below' => $s['resize_skip_below'],
			);
		}
		/** PixelCraft Pro replaces the target with its resizing rules here. */
		$target = apply_filters( 'pixelcraft_resize_target', $target, $id, $info );
		if ( ! is_array( $target ) ) {
			return null;
		}
		$w     = (int) ( $target['width'] ?? 0 );
		$h     = (int) ( $target['height'] ?? 0 );
		$crop  = ! empty( $target['crop'] ) && $w && $h;
		$below = (int) ( $target['skip_below'] ?? 0 );
		if ( $below && $info['width'] < $below && $info['height'] < $below ) {
			return null;
		}
		$too_big = ( $w && $info['width'] > $w ) || ( $h && $info['height'] > $h );
		if ( ! $too_big || ! image_resize_dimensions( $info['width'], $info['height'], $w, $h, $crop ) ) {
			return null;
		}
		return array( 'width' => $w, 'height' => $h, 'crop' => $crop, 'sharpen' => ! empty( $target['sharpen'] ) );
	}

	/** Write the resized image to a temp file. @return array{file:string,size:int,width:int,height:int}|\WP_Error */
	public static function make( string $path, array $info, array $target, array $o ): array|\WP_Error {
		$h = Image_Engine::load( $path, $info, true );
		if ( is_wp_error( $h ) ) {
			return $h;
		}
		$h = Image_Engine::resize( $h, $target['width'], $target['height'], $target['crop'], $target['sharpen'] );
		if ( is_wp_error( $h ) ) {
			return $h;
		}
		$lossy          = 'lossy' === $o['mode'];
		$o['quality']   = $lossy ? ( 'image/webp' === $info['mime'] ? $o['webp_input_quality'] : $o['quality'] ) : 92;
		$o['png_colors'] = 0;
		$file           = Image_Engine::encode( $h, $info['mime'], $o );
		$out            = is_wp_error( $file ) ? $file : array( 'file' => $file, 'size' => (int) filesize( $file ), 'width' => $h['width'], 'height' => $h['height'] );
		Image_Engine::free( $h );
		return $out;
	}
}
