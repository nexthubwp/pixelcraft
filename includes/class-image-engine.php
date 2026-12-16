<?php
/**
 * Decoding, resizing and encoding with Imagick or GD.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- local image files; failures are checked through return values.

/**
 * The server-side image engine. Every result is written to a temp file and checked (type, size, dimensions)
 * before a caller may use it; nothing here ever touches the source file.
 */
final class Image_Engine {

	/** Decoded image: { lib: 'imagick'|'gd', img: object, width: int, height: int }. */

	public static function supports( string $mime, string $lib = '' ): bool {
		static $cache = array();
		$key          = $mime . $lib;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$fmt = strtoupper( substr( $mime, 6 ) );
		$ok  = false;
		if ( 'gd' !== $lib && self::has_imagick() ) {
			$ok = in_array( $fmt, self::imagick_formats(), true ) && self::can_write( $fmt );
		}
		if ( ! $ok && 'imagick' !== $lib && extension_loaded( 'gd' ) ) {
			$gd = gd_info();
			$ok = match ( $fmt ) {
				'JPEG'  => ! empty( $gd['JPEG Support'] ),
				'PNG'   => ! empty( $gd['PNG Support'] ),
				'WEBP'  => ! empty( $gd['WebP Support'] ) && function_exists( 'imagewebp' ),
				'AVIF'  => ! empty( $gd['AVIF Support'] ) && function_exists( 'imageavif' ),
				default => false,
			};
		}
		$cache[ $key ] = $ok;
		return $ok;
	}

	public static function has_imagick(): bool {
		return extension_loaded( 'imagick' ) && class_exists( '\Imagick' ) && apply_filters( 'pixelcraft_use_imagick', true );
	}

	private static function imagick_formats(): array {
		static $f = null;
		$f      ??= array_map( 'strtoupper', \Imagick::queryFormats() );
		return $f;
	}

	/** ImageMagick often lists WebP/AVIF although it can only read them, so newer formats are tried for real (once a day). */
	private static function can_write( string $fmt ): bool {
		if ( ! in_array( $fmt, array( 'WEBP', 'AVIF' ), true ) ) {
			return true;
		}
		$key = 'pixelcraft_write_' . strtolower( $fmt );
		$was = get_transient( $key );
		if ( false !== $was ) {
			return '1' === (string) $was;
		}
		try {
			$i = new \Imagick();
			$i->newImage( 16, 16, 'red' );
			$i->setImageFormat( strtolower( $fmt ) );
			$b  = $i->getImageBlob();
			$ok = 'WEBP' === $fmt ? str_starts_with( $b, 'RIFF' ) : str_contains( substr( $b, 0, 64 ), 'ftypavif' );
			$i->clear();
		} catch ( \Throwable $e ) {
			$ok = false;
		}
		set_transient( $key, $ok ? '1' : '0', DAY_IN_SECONDS );
		return $ok;
	}

	/** Type and dimensions from the file's content (never from its name). */
	public static function inspect( string $path ): array|\WP_Error {
		$i = is_file( $path ) && filesize( $path ) > 0 ? @getimagesize( $path ) : false;
		if ( ! $i || empty( $i[0] ) || empty( $i[1] ) ) {
			return new \WP_Error( 'pixelcraft_corrupt', __( 'The file is damaged or is not an image.', 'pixelcraft' ) );
		}
		// Decoders quietly fill a cut-off file with grey. Check the structure, so a damaged upload is reported and never rewritten.
		$d      = (string) file_get_contents( $path );
		$intact = match ( $i['mime'] ) {
			'image/jpeg' => Image_Bytes::jpeg_parse( $d ),
			'image/png'  => Image_Bytes::png_parse( $d ),
			'image/webp' => Image_Bytes::webp_parse( $d ),
			default      => true,
		};
		if ( ! $intact ) {
			return new \WP_Error( 'pixelcraft_corrupt', __( 'The file is damaged or incomplete.', 'pixelcraft' ) );
		}
		return array(
			'width'    => (int) $i[0],
			'height'   => (int) $i[1],
			'mime'     => (string) $i['mime'],
			'channels' => (int) ( $i['channels'] ?? 3 ),
		);
	}

	/** Refuse images this server cannot hold in memory instead of crashing on them. */
	public static function fits_in_memory( array $info ): bool|\WP_Error {
		$mp = $info['width'] * $info['height'] / 1000000;
		if ( $mp > (int) Settings::get( 'max_megapixels' ) ) {
			/* translators: %s: megapixels. */
			return new \WP_Error( 'pixelcraft_too_large', sprintf( __( 'The image has %s megapixels, more than the limit in Settings.', 'pixelcraft' ), number_format_i18n( $mp, 1 ) ) );
		}
		wp_raise_memory_limit( 'image' );
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit > 0 && ! self::has_imagick() ) {
			// GD keeps 4 bytes per pixel, and needs a second copy while it converts.
			$need = $info['width'] * $info['height'] * 4 * 2.2;
			if ( memory_get_usage( true ) + $need > $limit * 0.9 ) {
				return new \WP_Error( 'pixelcraft_memory', __( 'The image is too large for the memory available to PHP on this server.', 'pixelcraft' ) );
			}
		}
		return true;
	}

	/** @return array{lib:string,img:object,width:int,height:int}|\WP_Error */
	public static function load( string $path, array $info, bool $rotate = false ): array|\WP_Error {
		$fits = self::fits_in_memory( $info );
		if ( is_wp_error( $fits ) ) {
			return $fits;
		}
		$orient = 1;
		if ( $rotate && 'image/jpeg' === $info['mime'] ) {
			$j      = Image_Bytes::jpeg_parse( (string) file_get_contents( $path ) );
			$orient = $j ? Image_Bytes::jpeg_orientation( $j['segments'] ) : 1;
		}
		if ( self::has_imagick() ) {
			try {
				$im = new \Imagick();
				$im->setResourceLimit( \Imagick::RESOURCETYPE_MEMORY, 256 * MB_IN_BYTES );
				$im->setResourceLimit( \Imagick::RESOURCETYPE_MAP, 512 * MB_IN_BYTES );
				$im->readImage( substr( $info['mime'], 6 ) . ':' . $path );
				if ( $orient > 1 ) {
					self::imagick_rotate( $im, $orient );
				}
				return array( 'lib' => 'imagick', 'img' => $im, 'width' => $im->getImageWidth(), 'height' => $im->getImageHeight() );
			} catch ( \Throwable $e ) {
				return new \WP_Error( 'pixelcraft_decode', __( 'The image could not be read: ', 'pixelcraft' ) . Logger::redact( $e->getMessage() ) );
			}
		}
		if ( 'image/jpeg' === $info['mime'] && 4 === $info['channels'] ) {
			return new \WP_Error( 'pixelcraft_cmyk', __( 'CMYK images need the Imagick extension.', 'pixelcraft' ) );
		}
		$fn = array( 'image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp' )[ $info['mime'] ] ?? '';
		$im = $fn && function_exists( $fn ) ? @$fn( $path ) : false;
		if ( ! $im ) {
			return new \WP_Error( 'pixelcraft_decode', __( 'The image could not be read by this server.', 'pixelcraft' ) );
		}
		if ( ! imageistruecolor( $im ) ) {
			imagepalettetotruecolor( $im );
		}
		imagealphablending( $im, false );
		imagesavealpha( $im, true );
		if ( $orient > 1 ) {
			$im = self::gd_rotate( $im, $orient );
		}
		return array( 'lib' => 'gd', 'img' => $im, 'width' => imagesx( $im ), 'height' => imagesy( $im ) );
	}

	private static function imagick_rotate( \Imagick $im, int $o ): void {
		if ( in_array( $o, array( 2, 5, 7 ), true ) ) {
			$im->flopImage();
		} elseif ( 4 === $o ) {
			$im->flipImage();
		}
		$deg = array( 3 => 180, 5 => 270, 6 => 90, 7 => 90, 8 => 270 )[ $o ] ?? 0;
		if ( $deg ) {
			$im->rotateImage( '#000', $deg );
		}
		$im->setImageOrientation( \Imagick::ORIENTATION_TOPLEFT );
	}

	private static function gd_rotate( \GdImage $im, int $o ): \GdImage {
		if ( in_array( $o, array( 2, 5, 7 ), true ) ) {
			imageflip( $im, IMG_FLIP_HORIZONTAL );
		} elseif ( 4 === $o ) {
			imageflip( $im, IMG_FLIP_VERTICAL );
		}
		$deg = array( 3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90 )[ $o ] ?? 0; // GD turns counter-clockwise.
		return $deg ? ( imagerotate( $im, $deg, 0 ) ?: $im ) : $im;
	}

	/** Resize in memory. $crop cuts to the exact box around the centre. */
	public static function resize( array $h, int $w, int $ht, bool $crop = false, bool $sharpen = false ): array|\WP_Error {
		$dims = image_resize_dimensions( $h['width'], $h['height'], $w, $ht, $crop );
		if ( ! $dims ) {
			return $h;
		}
		list( , , $sx, $sy, $dw, $dh, $sw, $sh ) = array_map( 'intval', $dims );
		try {
			if ( 'imagick' === $h['lib'] ) {
				if ( $crop ) {
					$h['img']->cropImage( $sw, $sh, $sx, $sy );
					$h['img']->setImagePage( $sw, $sh, 0, 0 );
				}
				$h['img']->resizeImage( $dw, $dh, \Imagick::FILTER_LANCZOS, 1 );
				if ( $sharpen ) {
					$h['img']->unsharpMaskImage( 0.25, 0.25, 8, 0.065 );
				}
			} else {
				$new = imagecreatetruecolor( $dw, $dh );
				imagealphablending( $new, false );
				imagesavealpha( $new, true );
				imagecopyresampled( $new, $h['img'], 0, 0, $sx, $sy, $dw, $dh, $sw, $sh );
				if ( $sharpen ) {
					imageconvolution( $new, array( array( -1, -1, -1 ), array( -1, 24, -1 ), array( -1, -1, -1 ) ), 16, 0 );
				}
				$h['img'] = $new;
			}
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'pixelcraft_resize', Logger::redact( $e->getMessage() ) );
		}
		$h['width']  = $dw;
		$h['height'] = $dh;
		return $h;
	}

	/**
	 * Encode a decoded image into a new temp file.
	 *
	 * Options: quality, lossless, progressive, chroma (420|444), png_colors, effort (0-6), keep_meta.
	 * @return string|\WP_Error temp file path
	 */
	public static function encode( array $h, string $mime, array $o = array() ): string|\WP_Error {
		$o += array( 'quality' => 82, 'lossless' => false, 'progressive' => true, 'chroma' => '420', 'png_colors' => 0, 'effort' => 4, 'keep_meta' => false );
		if ( ! self::supports( $mime, $h['lib'] ) ) {
			/* translators: %s: image type. */
			return new \WP_Error( 'pixelcraft_unsupported', sprintf( __( 'This server cannot write %s images.', 'pixelcraft' ), strtoupper( substr( $mime, 6 ) ) ) );
		}
		$tmp = Filesystem::temp_file( str_replace( 'jpeg', 'jpg', substr( $mime, 6 ) ) );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		try {
			$ok = 'imagick' === $h['lib'] ? self::encode_imagick( $h['img'], $mime, $o, $tmp ) : self::encode_gd( $h['img'], $mime, $o, $tmp );
		} catch ( \Throwable $e ) {
			Filesystem::delete( $tmp );
			return new \WP_Error( 'pixelcraft_encode', Logger::redact( $e->getMessage() ) );
		}
		clearstatcache( true, $tmp );
		$check = $ok ? self::verify( $tmp, $mime, $h['width'], $h['height'] ) : new \WP_Error( 'pixelcraft_encode', __( 'The image could not be written.', 'pixelcraft' ) );
		if ( is_wp_error( $check ) ) {
			Filesystem::delete( $tmp );
			return $check;
		}
		return $tmp;
	}

	private static function encode_imagick( \Imagick $src, string $mime, array $o, string $tmp ): bool {
		$im  = clone $src;
		$fmt = substr( $mime, 6 );
		$im->setImageFormat( $fmt );
		if ( ! $o['keep_meta'] ) {
			$icc = $im->getImageProfiles( 'icc', true );
			$im->stripImage();
			if ( ! empty( $icc['icc'] ) ) {
				$im->profileImage( 'icc', $icc['icc'] );
			}
		}
		if ( 'image/jpeg' === $mime ) {
			$im->setImageCompression( \Imagick::COMPRESSION_JPEG );
			$im->setImageCompressionQuality( (int) $o['quality'] );
			$im->setSamplingFactors( '444' === (string) $o['chroma'] ? array( '1x1', '1x1', '1x1' ) : array( '2x2', '1x1', '1x1' ) );
			$im->setInterlaceScheme( $o['progressive'] ? \Imagick::INTERLACE_JPEG : \Imagick::INTERLACE_NO );
			$im->setOption( 'jpeg:optimize-coding', 'true' );
		} elseif ( 'image/png' === $mime ) {
			$im->setInterlaceScheme( \Imagick::INTERLACE_NO );
			$im->setOption( 'png:compression-level', '9' );
			$im->setOption( 'png:compression-filter', '5' );
			$im->setOption( 'png:compression-strategy', '1' );
			$im->setOption( 'png:exclude-chunk', 'tEXt,zTXt,iTXt,tIME,date,eXIf' );
			if ( $o['png_colors'] ) {
				$im->quantizeImage( (int) $o['png_colors'], \Imagick::COLORSPACE_SRGB, 0, true, false );
				$im->setImageDepth( 8 );
				$im->setOption( 'png:compression-filter', '0' );
				$im->setOption( 'png:format', 'png8' );
			}
		} else {
			$im->setImageCompressionQuality( (int) $o['quality'] );
			if ( 'image/webp' === $mime ) {
				$im->setOption( 'webp:method', (string) (int) $o['effort'] );
				$im->setOption( 'webp:alpha-quality', '95' );
				$im->setOption( 'webp:lossless', $o['lossless'] ? 'true' : 'false' );
			} elseif ( 'image/avif' === $mime ) {
				$im->setOption( 'heic:speed', (string) max( 0, 9 - (int) $o['effort'] ) );
			}
		}
		return $im->writeImage( $fmt . ':' . $tmp );
	}

	private static function encode_gd( \GdImage $im, string $mime, array $o, string $tmp ): bool {
		switch ( $mime ) {
			case 'image/jpeg':
				imageinterlace( $im, (bool) $o['progressive'] );
				return imagejpeg( $im, $tmp, (int) $o['quality'] );
			case 'image/png':
				if ( $o['png_colors'] ) {
					$copy = imagecreatetruecolor( imagesx( $im ), imagesy( $im ) );
					imagecopy( $copy, $im, 0, 0, 0, 0, imagesx( $im ), imagesy( $im ) );
					imagetruecolortopalette( $copy, true, (int) $o['png_colors'] );
					return imagepng( $copy, $tmp, 9, PNG_NO_FILTER );
				}
				return imagepng( $im, $tmp, 9, PNG_ALL_FILTERS );
			case 'image/webp':
				return imagewebp( $im, $tmp, $o['lossless'] ? IMG_WEBP_LOSSLESS : (int) $o['quality'] );
			case 'image/avif':
				return imageavif( $im, $tmp, (int) $o['quality'], 6 );
		}
		return false;
	}

	/** A result only counts when it can be read back with the right type and dimensions. */
	public static function verify( string $file, string $mime, int $w, int $h ): bool|\WP_Error {
		clearstatcache( true, $file );
		$bad = new \WP_Error( 'pixelcraft_verify', __( 'The new file did not pass the check, so the original was kept.', 'pixelcraft' ) );
		if ( ! is_file( $file ) || filesize( $file ) < 20 ) {
			return $bad;
		}
		if ( 'image/avif' === $mime ) {
			// getimagesize() knows AVIF dimensions only from PHP 8.2; check the container, and the size where possible.
			if ( ! str_contains( (string) file_get_contents( $file, false, null, 0, 64 ), 'ftypavif' ) ) {
				return $bad;
			}
			if ( self::has_imagick() ) {
				try {
					$p = new \Imagick();
					$p->pingImage( 'avif:' . $file );
					return $p->getImageWidth() === $w && $p->getImageHeight() === $h ? true : $bad;
				} catch ( \Throwable $e ) {
					return $bad;
				}
			}
			return true;
		}
		$i = self::inspect( $file );
		return ! is_wp_error( $i ) && $i['mime'] === $mime && $i['width'] === $w && $i['height'] === $h ? true : $bad;
	}

	/** Average error between two images, 0 (same) to 1. Null when it cannot be measured (no Imagick). */
	public static function difference( array $h, string $file, string $mime ): ?float {
		if ( 'imagick' !== $h['lib'] ) {
			return null;
		}
		try {
			$a = clone $h['img'];
			$b = new \Imagick( substr( $mime, 6 ) . ':' . $file );
			// Flatten on grey so differences in transparent areas count too.
			foreach ( array( $a, $b ) as $i ) {
				$i->setImageBackgroundColor( '#808080' );
				$i->setImageAlphaChannel( \Imagick::ALPHACHANNEL_REMOVE );
				$i->stripImage();
			}
			return (float) $a->getImageDistortion( $b, \Imagick::METRIC_ROOTMEANSQUAREDERROR );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	public static function free( ?array &$h ): void {
		if ( $h && 'imagick' === $h['lib'] ) {
			$h['img']->clear();
		}
		$h = null;
	}

	/* ---------- one file ---------- */

	/**
	 * Compress one file into a temp file.
	 *
	 * @return array{file:string,size:int}|\WP_Error|null Null when the original is already as small as it gets.
	 */
	public static function compress( string $path, array $info, array $o ): array|\WP_Error|null {
		$size  = (int) filesize( $path );
		$bytes = (string) file_get_contents( $path );
		$mime  = $info['mime'];
		$best  = null;
		$take  = static function ( string|\WP_Error|false $file ) use ( &$best, $size ): void {
			if ( ! is_string( $file ) ) {
				return;
			}
			clearstatcache( true, $file );
			$n = (int) filesize( $file );
			if ( $n > 0 && $n < $size && ( ! $best || $n < $best['size'] ) ) {
				if ( $best ) {
					Filesystem::delete( $best['file'] );
				}
				$best = array( 'file' => $file, 'size' => $n );
			} else {
				Filesystem::delete( $file );
			}
		};
		$store = static function ( string|false $data ) use ( $info, $mime ): string|false {
			if ( ! is_string( $data ) ) {
				return false;
			}
			$tmp = Filesystem::temp_file( str_replace( 'jpeg', 'jpg', substr( $mime, 6 ) ) );
			if ( is_wp_error( $tmp ) || ! @file_put_contents( $tmp, $data ) ) {
				return false;
			}
			if ( true !== self::verify( $tmp, $mime, $info['width'], $info['height'] ) ) {
				Filesystem::delete( $tmp );
				return false;
			}
			return $tmp;
		};
		$lossy = 'lossy' === $o['mode'];

		switch ( $mime ) {
			case 'image/jpeg':
				if ( ! Image_Bytes::jpeg_parse( $bytes ) ) {
					return new \WP_Error( 'pixelcraft_corrupt', __( 'The JPEG file is damaged or incomplete.', 'pixelcraft' ) );
				}
				if ( empty( $o['keep_meta'] ) ) {
					$take( $store( Image_Bytes::jpeg_strip( $bytes ) ) );
				}
				if ( $lossy ) {
					$h = self::load( $path, $info );
					if ( is_wp_error( $h ) ) {
						$best && Filesystem::delete( $best['file'] );
						return $h;
					}
					$o['quality'] = (int) apply_filters( 'pixelcraft_encode_quality', $o['quality'], $h, $mime, $o );
					$new          = self::encode( $h, $mime, $o );
					self::free( $h );
					if ( is_string( $new ) && empty( $o['keep_meta'] ) ) {
						// Put the colour profile and orientation back.
						$fixed = $store( Image_Bytes::jpeg_carry_over( $bytes, (string) file_get_contents( $new ), true ) );
						Filesystem::delete( $new );
						$new = $fixed;
					}
					if ( is_wp_error( $new ) ) {
						$best && Filesystem::delete( $best['file'] );
						return $new;
					}
					$take( $new );
				}
				break;

			case 'image/png':
				if ( ! Image_Bytes::png_parse( $bytes ) ) {
					return new \WP_Error( 'pixelcraft_corrupt', __( 'The PNG file is damaged or incomplete.', 'pixelcraft' ) );
				}
				if ( Image_Bytes::png_is_animated( $bytes ) ) {
					return new \WP_Error( 'pixelcraft_skip', __( 'Animated PNG files are left as they are.', 'pixelcraft' ) );
				}
				$fits = self::fits_in_memory( $info );
				if ( is_wp_error( $fits ) ) {
					return $fits;
				}
				$take( $store( Image_Bytes::png_recompress( $bytes ) ) );
				$h = self::load( $path, $info );
				if ( is_wp_error( $h ) ) {
					$best && Filesystem::delete( $best['file'] );
					return $h;
				}
				if ( 'imagick' === $h['lib'] ) {
					$new = self::encode( $h, $mime, array( 'png_colors' => 0 ) + $o );
					// Accept only when every pixel is the same.
					if ( is_string( $new ) && self::same_pixels( $h['img'], $new ) ) {
						$take( $new );
					} elseif ( is_string( $new ) ) {
						Filesystem::delete( $new );
					}
				}
				$alpha = in_array( ord( $bytes[25] ), array( 4, 6 ), true ) || str_contains( substr( $bytes, 0, 4096 ), 'tRNS' );
				if ( $lossy && ! empty( $o['png_colors'] ) && ( 'imagick' === $h['lib'] || ! $alpha ) ) {
					$new = self::encode( $h, $mime, $o );
					if ( is_string( $new ) ) {
						// Gradients and photos can look bad in 256 colours: keep the lossless result then.
						$diff = self::difference( $h, $new, $mime );
						if ( null !== $diff && $diff > (float) ( $o['max_diff'] ?? 0.02 ) ) {
							Filesystem::delete( $new );
						} else {
							$take( $new );
						}
					}
				}
				self::free( $h );
				break;

			case 'image/webp':
				if ( ! Image_Bytes::webp_parse( $bytes ) ) {
					return new \WP_Error( 'pixelcraft_corrupt', __( 'The WebP file is damaged or incomplete.', 'pixelcraft' ) );
				}
				if ( empty( $o['keep_meta'] ) ) {
					$take( $store( Image_Bytes::webp_strip( $bytes ) ) );
				}
				if ( $lossy && ! Image_Bytes::webp_is_animated( $bytes ) && ! Image_Bytes::webp_is_lossless( $bytes ) ) {
					$h = self::load( $path, $info );
					if ( ! is_wp_error( $h ) ) {
						$take( self::encode( $h, $mime, array( 'quality' => $o['webp_input_quality'] ?? 80 ) + $o ) );
						self::free( $h );
					}
				}
				break;

			case 'image/gif':
				if ( ! self::has_imagick() ) {
					return new \WP_Error( 'pixelcraft_skip', __( 'GIF optimization needs the Imagick extension.', 'pixelcraft' ) );
				}
				$take( self::compress_gif( $path, $info ) );
				break;

			default:
				return new \WP_Error( 'pixelcraft_skip', __( 'This image type is not supported.', 'pixelcraft' ) );
		}
		return $best;
	}

	private static function same_pixels( \Imagick $a, string $file ): bool {
		try {
			$x = clone $a;
			$y = new \Imagick( 'png:' . $file );
			foreach ( array( $x, $y ) as $i ) {
				$i->setImageType( \Imagick::IMGTYPE_TRUECOLORMATTE );
				$i->setImageDepth( 16 );
			}
			return $x->getImageSignature() === $y->getImageSignature();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** Frame optimization for GIFs. The result is used only when every rendered frame is identical to the original. */
	private static function compress_gif( string $path, array $info ): string|false {
		$fits = self::fits_in_memory( $info );
		if ( is_wp_error( $fits ) ) {
			return false;
		}
		$tmp = Filesystem::temp_file( 'gif' );
		if ( is_wp_error( $tmp ) ) {
			return false;
		}
		try {
			$src = new \Imagick( 'gif:' . $path );
			if ( $src->getNumberImages() * $info['width'] * $info['height'] > 40000000 ) {
				return false;
			}
			$full = $src->coalesceImages();
			$opt  = $full->deconstructImages();
			foreach ( $opt as $f ) {
				$f->stripImage();
			}
			$opt->writeImages( 'gif:' . $tmp, true );
			$back = ( new \Imagick( 'gif:' . $tmp ) )->coalesceImages();
			$same = $back->getNumberImages() === $full->getNumberImages() && $back->getImageIterations() === $full->getImageIterations();
			for ( $n = 0, $c = $full->getNumberImages(); $same && $n < $c; $n++ ) {
				$full->setIteratorIndex( $n );
				$back->setIteratorIndex( $n );
				$same = $full->getImageSignature() === $back->getImageSignature() && $full->getImageDelay() === $back->getImageDelay();
			}
			if ( $same ) {
				return $tmp;
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		Filesystem::delete( $tmp );
		return false;
	}
}
