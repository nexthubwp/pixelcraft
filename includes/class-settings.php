<?php
/**
 * Settings: one option, strict schema.
 *
 * @package PixelCraft
 */

namespace PixelCraft;

defined( 'ABSPATH' ) || exit;

/** Reads, validates and saves the plugin settings. */
final class Settings {

	public const OPTION = 'pixelcraft_settings';

	/** Schema: key => [ type, default, extra ]. */
	private static function schema(): array {
		return array(
			'replace_consent'     => array( 'enum', '', array( '', 'replace', 'backup' ) ),
			'auto_optimize'       => array( 'bool', false ),
			'mode'                => array( 'enum', 'lossless', array( 'lossless', 'lossy' ) ),
			'jpeg_quality'        => array( 'int', 82, array( 40, 100 ) ),
			'webp_input_quality'  => array( 'int', 80, array( 40, 100 ) ),
			'png_lossy'           => array( 'bool', true ),
			'formats'             => array( 'list', array( 'jpeg', 'png', 'webp', 'gif' ), array( 'jpeg', 'png', 'webp', 'gif' ) ),
			'optimize_thumbnails' => array( 'bool', true ),
			'webp_enabled'        => array( 'bool', true ),
			'webp_auto'           => array( 'bool', true ),
			'webp_quality'        => array( 'int', 80, array( 40, 100 ) ),
			'webp_delivery'       => array( 'bool', true ),
			'lazy_enabled'        => array( 'bool', true ),
			'lazy_iframes'        => array( 'bool', true ),
			'lazy_exclude'        => array( 'lines', array() ),
			'lazy_skip_logo'      => array( 'bool', true ),
			'lazy_skip_featured'  => array( 'bool', true ),
			'resize_enabled'      => array( 'bool', false ),
			'resize_width'        => array( 'int', 2560, array( 0, 10000 ) ),
			'resize_height'       => array( 'int', 2560, array( 0, 10000 ) ),
			'resize_skip_below'   => array( 'int', 0, array( 0, 10000 ) ),
			'batch_size'          => array( 'int', 10, array( 1, 50 ) ),
			'background'          => array( 'bool', true ),
			'time_limit'          => array( 'int', 20, array( 5, 55 ) ),
			'max_megapixels'      => array( 'int', 60, array( 5, 250 ) ),
			'sanitize_svg'        => array( 'bool', true ),
			'log_days'            => array( 'int', 30, array( 1, 365 ) ),
			'delete_data'         => array( 'bool', false ),
		);
	}

	public static function defaults(): array {
		return array_map( static fn( $s ) => $s[1], self::schema() );
	}

	public static function install(): void {
		add_option( self::OPTION, self::defaults(), '', true );
	}

	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::schema() ) : array() );
	}

	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	/** Merge validated values. Unknown keys are ignored, invalid values return an error and nothing is saved. */
	public static function update( array $input ): array|\WP_Error {
		$current = self::all();
		$clean   = self::validate( $input, self::schema() );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$next = array_merge( $current, $clean );
		update_option( self::OPTION, $next, true );
		/** Fires after settings change. */
		do_action( 'pixelcraft_settings_updated', $next, $current );
		return $next;
	}

	/** Shared validator (PixelCraft Pro validates its own settings with it too). */
	public static function validate( array $input, array $schema ): array|\WP_Error {
		$out = array();
		foreach ( $input as $key => $value ) {
			if ( ! is_string( $key ) || ! isset( $schema[ $key ] ) ) {
				continue;
			}
			list( $type ) = $schema[ $key ];
			$rule         = $schema[ $key ][2] ?? null;
			$bad          = false;
			switch ( $type ) {
				case 'bool':
					$out[ $key ] = rest_sanitize_boolean( $value );
					break;
				case 'int':
					$bad         = ! is_numeric( $value ) || (int) $value < $rule[0] || (int) $value > $rule[1];
					$out[ $key ] = (int) ( is_numeric( $value ) ? $value : 0 );
					break;
				case 'enum':
					$bad         = ! in_array( $value, $rule, true );
					$out[ $key ] = $value;
					break;
				case 'list':
					$out[ $key ] = array_values( array_intersect( $rule, (array) $value ) );
					break;
				case 'text':
					$out[ $key ] = mb_substr( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), 0, $rule ?? 300 );
					break;
				case 'lines':
					$lines = is_array( $value ) ? $value : preg_split( '/\R/', (string) $value );
					$lines = array_map( static fn( $l ) => mb_substr( sanitize_text_field( is_scalar( $l ) ? (string) $l : '' ), 0, 200 ), $lines );
					$out[ $key ] = array_slice( array_values( array_unique( array_filter( $lines, 'strlen' ) ) ), 0, 200 );
					break;
				default:
					$res = call_user_func( $rule, $value );
					if ( is_wp_error( $res ) ) {
						return $res;
					}
					$out[ $key ] = $res;
			}
			if ( $bad ) {
				/* translators: %s: setting name. */
				return new \WP_Error( 'pixelcraft_invalid_setting', sprintf( __( 'The value for "%s" is not valid.', 'pixelcraft' ), $key ), array( 'status' => 400 ) );
			}
		}
		return $out;
	}
}
