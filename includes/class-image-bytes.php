<?php
/**
 * Byte-level, pixel-identical image work (no decoding, no quality loss).
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/**
 * Lossless building blocks in plain PHP:
 *  - JPEG: drops metadata segments, keeps the compressed image data, colour profile and orientation.
 *  - PNG:  drops text/time chunks and recompresses the image stream with the strongest deflate setting.
 *  - WebP: drops EXIF/XMP chunks.
 * Every method returns false when the file is not exactly what it expects, so a damaged image is never rewritten.
 */
final class Image_Bytes {

	/* ---------- JPEG ---------- */

	/** @return array{segments:array<array{0:int,1:string}>,scan:string}|false */
	public static function jpeg_parse( string $d ): array|false {
		$len = strlen( $d );
		if ( $len < 4 || "\xFF\xD8" !== substr( $d, 0, 2 ) ) {
			return false;
		}
		$p    = 2;
		$segs = array();
		while ( $p + 4 <= $len ) {
			if ( "\xFF" !== $d[ $p ] ) {
				return false;
			}
			while ( $p < $len && "\xFF" === $d[ $p ] ) {
				++$p;
			}
			$m = ord( $d[ $p ] ?? "\0" );
			++$p;
			if ( $p + 2 > $len ) {
				return false;
			}
			$l = unpack( 'n', $d, $p )[1];
			if ( $l < 2 || $p + $l > $len ) {
				return false;
			}
			if ( 0xDA === $m ) {
				// Image data never contains an end marker, so the first one is where this picture ends. None: the file was cut off.
				$end = strpos( $d, "\xFF\xD9", $p + $l );
				return false === $end ? false : array( 'segments' => $segs, 'scan' => "\xFF\xDA" . substr( $d, $p, $end + 2 - $p ) );
			}
			$segs[] = array( $m, substr( $d, $p + 2, $l - 2 ) );
			$p     += $l;
		}
		return false;
	}

	public static function jpeg_build( array $segs, string $scan ): string {
		$o = "\xFF\xD8";
		foreach ( $segs as list( $m, $b ) ) {
			$o .= "\xFF" . chr( $m ) . pack( 'n', strlen( $b ) + 2 ) . $b;
		}
		return $o . $scan;
	}

	/** Remove EXIF, XMP, IPTC, thumbnails and comments. Keeps the ICC profile, the Adobe colour marker and the orientation. */
	public static function jpeg_strip( string $d ): string|false {
		$j = self::jpeg_parse( $d );
		if ( ! $j ) {
			return false;
		}
		$orient = self::jpeg_orientation( $j['segments'] );
		$keep   = array();
		foreach ( $j['segments'] as $s ) {
			list( $m, $b ) = $s;
			$is_meta       = ( $m >= 0xE1 && $m <= 0xEF ) || 0xFE === $m;
			if ( ! $is_meta || ( 0xE2 === $m && str_starts_with( $b, 'ICC_PROFILE' ) ) || ( 0xEE === $m && str_starts_with( $b, 'Adobe' ) ) ) {
				$keep[] = $s;
			}
		}
		if ( $orient > 1 ) {
			$keep = self::with_orientation( $keep, $orient );
		}
		return self::jpeg_build( $keep, $j['scan'] );
	}

	public static function jpeg_orientation( array $segs ): int {
		foreach ( $segs as list( $m, $b ) ) {
			if ( 0xE1 !== $m || ! str_starts_with( $b, "Exif\0\0" ) || strlen( $b ) < 16 ) {
				continue;
			}
			$t  = substr( $b, 6 );
			$le = str_starts_with( $t, 'II' );
			$s  = $le ? 'v' : 'n';
			$l  = $le ? 'V' : 'N';
			$o  = unpack( $l, $t, 4 )[1];
			if ( $o + 2 > strlen( $t ) ) {
				return 1;
			}
			$n = unpack( $s, $t, $o )[1];
			for ( $i = 0; $i < $n && $o + 14 + $i * 12 <= strlen( $t ); $i++ ) {
				$e = $o + 2 + $i * 12;
				if ( 0x0112 === unpack( $s, $t, $e )[1] ) {
					$v = unpack( $s, $t, $e + 8 )[1];
					return $v >= 1 && $v <= 8 ? $v : 1;
				}
			}
		}
		return 1;
	}

	private static function with_orientation( array $segs, int $o ): array {
		$exif = "Exif\0\0MM\0\x2A" . pack( 'N', 8 ) . pack( 'n', 1 ) . pack( 'nnNnn', 0x0112, 3, 1, $o, 0 ) . pack( 'N', 0 );
		$at   = ( isset( $segs[0] ) && 0xE0 === $segs[0][0] ) ? 1 : 0;
		array_splice( $segs, $at, 0, array( array( 0xE1, $exif ) ) );
		return $segs;
	}

	/** Copy colour profile and orientation from the original into a re-encoded JPEG (GD drops both). */
	public static function jpeg_carry_over( string $from, string $to, bool $orientation ): string|false {
		$a = self::jpeg_parse( $from );
		$b = self::jpeg_parse( $to );
		if ( ! $a || ! $b ) {
			return false;
		}
		$icc = array_filter( $a['segments'], static fn( $s ) => 0xE2 === $s[0] && str_starts_with( $s[1], 'ICC_PROFILE' ) );
		$out = array_values( array_filter( $b['segments'], static fn( $s ) => ! ( ( $s[0] >= 0xE1 && $s[0] <= 0xEF && 0xEE !== $s[0] ) || 0xFE === $s[0] ) ) );
		array_splice( $out, ( isset( $out[0] ) && 0xE0 === $out[0][0] ) ? 1 : 0, 0, array_values( $icc ) );
		$o = $orientation ? self::jpeg_orientation( $a['segments'] ) : 1;
		if ( $o > 1 ) {
			$out = self::with_orientation( $out, $o );
		}
		return self::jpeg_build( $out, $b['scan'] );
	}

	/** Raw ICC profile of a JPEG, or ''. */
	public static function jpeg_icc( string $d ): string {
		$j   = self::jpeg_parse( $d );
		$out = '';
		foreach ( $j ? $j['segments'] : array() as list( $m, $b ) ) {
			if ( 0xE2 === $m && str_starts_with( $b, 'ICC_PROFILE' ) ) {
				$out .= substr( $b, 14 );
			}
		}
		return $out;
	}

	/* ---------- PNG ---------- */

	/** @return array<array{0:string,1:string}>|false */
	public static function png_parse( string $d ): array|false {
		if ( "\x89PNG\r\n\x1A\n" !== substr( $d, 0, 8 ) ) {
			return false;
		}
		$p   = 8;
		$len = strlen( $d );
		$out = array();
		while ( $p + 12 <= $len ) {
			$l = unpack( 'N', $d, $p )[1];
			if ( $p + 12 + $l > $len ) {
				return false;
			}
			$type = substr( $d, $p + 4, 4 );
			$body = substr( $d, $p + 8, $l );
			if ( unpack( 'N', $d, $p + 8 + $l )[1] !== crc32( $type . $body ) ) {
				return false;
			}
			$out[] = array( $type, $body );
			$p    += 12 + $l;
			if ( 'IEND' === $type ) {
				return $out;
			}
		}
		return false;
	}

	private static function png_build( array $chunks ): string {
		$o = "\x89PNG\r\n\x1A\n";
		foreach ( $chunks as list( $t, $b ) ) {
			$o .= pack( 'N', strlen( $b ) ) . $t . $b . pack( 'N', crc32( $t . $b ) );
		}
		return $o;
	}

	public static function png_is_animated( string $d ): bool {
		$c = self::png_parse( $d );
		return $c && in_array( 'acTL', array_column( $c, 0 ), true );
	}

	/** Same pixels, smaller stream. */
	public static function png_recompress( string $d ): string|false {
		$chunks = self::png_parse( $d );
		if ( ! $chunks || 'IHDR' !== $chunks[0][0] ) {
			return false;
		}
		$keep = array( 'IHDR', 'PLTE', 'tRNS', 'cHRM', 'gAMA', 'iCCP', 'sBIT', 'sRGB', 'cICP', 'bKGD', 'pHYs', 'IDAT', 'IEND' );
		$idat = '';
		$out  = array();
		foreach ( $chunks as $c ) {
			if ( 'IDAT' === $c[0] ) {
				if ( '' === $idat ) {
					$out[] = array( 'IDAT', '' );
				}
				$idat .= $c[1];
			} elseif ( in_array( $c[0], $keep, true ) ) {
				$out[] = $c;
			} elseif ( ctype_upper( $c[0][0] ) ) {
				return false; // An unknown critical chunk: leave the file alone.
			}
		}
		$raw = @gzuncompress( $idat ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- damaged data is reported by the return value.
		if ( false === $raw ) {
			return false;
		}
		$best = $idat;
		foreach ( array( ZLIB_DEFAULT_STRATEGY, ZLIB_FILTERED, ZLIB_RLE ) as $strategy ) {
			$ctx = deflate_init( ZLIB_ENCODING_DEFLATE, array( 'level' => 9, 'memory' => 9, 'window' => 15, 'strategy' => $strategy ) );
			$try = $ctx ? deflate_add( $ctx, $raw, ZLIB_FINISH ) : false;
			if ( is_string( $try ) && strlen( $try ) < strlen( $best ) ) {
				$best = $try;
			}
		}
		foreach ( $out as &$c ) {
			if ( 'IDAT' === $c[0] ) {
				$c[1] = $best;
			}
		}
		return self::png_build( $out );
	}

	/* ---------- WebP ---------- */

	/** @return array<array{0:string,1:string}>|false */
	public static function webp_parse( string $d ): array|false {
		if ( 'RIFF' !== substr( $d, 0, 4 ) || 'WEBP' !== substr( $d, 8, 4 ) ) {
			return false;
		}
		$len = strlen( $d );
		$p   = 12;
		$out = array();
		while ( $p + 8 <= $len ) {
			$l = unpack( 'V', $d, $p + 4 )[1];
			if ( $p + 8 + $l > $len ) {
				return false;
			}
			$out[] = array( substr( $d, $p, 4 ), substr( $d, $p + 8, $l ) );
			$p    += 8 + $l + ( $l & 1 );
		}
		return $out ?: false;
	}

	public static function webp_is_animated( string $d ): bool {
		$c = self::webp_parse( $d );
		return $c && in_array( 'ANIM', array_column( $c, 0 ), true );
	}

	public static function webp_is_lossless( string $d ): bool {
		$c = self::webp_parse( $d );
		return $c && in_array( 'VP8L', array_column( $c, 0 ), true );
	}

	public static function webp_strip( string $d ): string|false {
		$c = self::webp_parse( $d );
		if ( ! $c ) {
			return false;
		}
		$body = 'WEBP';
		foreach ( $c as list( $t, $b ) ) {
			if ( 'EXIF' === $t || 'XMP ' === $t ) {
				continue;
			}
			if ( 'VP8X' === $t ) {
				$b[0] = chr( ord( $b[0] ) & ~0x0C ); // Clear the "has EXIF" and "has XMP" flags.
			}
			$body .= $t . pack( 'V', strlen( $b ) ) . $b . ( strlen( $b ) & 1 ? "\0" : '' );
		}
		return 'RIFF' . pack( 'V', strlen( $body ) ) . $body;
	}
}
