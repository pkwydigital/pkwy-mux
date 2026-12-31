<?php
/**
 * Helpers for reading Salient theme settings (colors, etc.) so MUX embeds
 * can inherit theme styling without manual config.
 *
 * Salient stores theme options through Redux Framework. The actual option
 * key varies by install:
 *   - `salient_redux` (most common, modern)
 *   - `salient`        (older / some imports)
 *   - `nectar-options` (legacy)
 *
 * We try them in order and cache the result for the request.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Salient_Theme {

	/** @var array<string,string>|null */
	private static $colors_cache = null;

	/**
	 * Returns Salient's theme colors keyed by canonical name. Empty values
	 * are dropped. Keys: `accent`, `extra1`, `extra2`, `extra3`.
	 *
	 * @return array<string,string>
	 */
	public static function colors() {
		if ( null !== self::$colors_cache ) {
			return self::$colors_cache;
		}

		$opts = self::read_options();
		$out  = array();

		$pairs = array(
			'accent' => array( 'accent-color', 'accent_color', 'accentColor' ),
			'extra1' => array( 'extra-color-1', 'extra_color_1' ),
			'extra2' => array( 'extra-color-2', 'extra_color_2' ),
			'extra3' => array( 'extra-color-3', 'extra_color_3' ),
		);

		foreach ( $pairs as $canon => $aliases ) {
			foreach ( $aliases as $key ) {
				if ( isset( $opts[ $key ] ) && '' !== $opts[ $key ] ) {
					$out[ $canon ] = self::color( $opts[ $key ] );
					break;
				}
			}
		}

		self::$colors_cache = $out;
		return $out;
	}

	/**
	 * Resolves a theme-color slug (as used by Salient's VC params, e.g.
	 * "Accent-Color", "Extra-Color-1") to an actual CSS color value.
	 *
	 * Returns '' if no match.
	 */
	public static function color_value_from_slug( $slug ) {
		$slug = strtolower( str_replace( '_', '-', (string) $slug ) );
		$colors = self::colors();
		switch ( $slug ) {
			case 'accent-color':
			case 'default-accent-color':
				return isset( $colors['accent'] ) ? $colors['accent'] : '';
			case 'extra-color-1':
			case 'default-extra-color-1':
				return isset( $colors['extra1'] ) ? $colors['extra1'] : '';
			case 'extra-color-2':
			case 'default-extra-color-2':
				return isset( $colors['extra2'] ) ? $colors['extra2'] : '';
			case 'extra-color-3':
			case 'default-extra-color-3':
				return isset( $colors['extra3'] ) ? $colors['extra3'] : '';
		}
		return '';
	}

	private static function read_options() {
		$candidate_keys = array( 'salient_redux', 'salient', 'nectar-options', 'nectar_options' );
		foreach ( $candidate_keys as $key ) {
			$opt = get_option( $key );
			if ( is_array( $opt ) && ! empty( $opt ) ) {
				return $opt;
			}
		}
		return array();
	}

	/**
	 * Salient stores colors as either '#RRGGBB', 'rgba(...)', or sometimes as
	 * an array {'color' => '#xxx', 'alpha' => '1'} (Redux color picker output).
	 */
	private static function color( $value ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['color'] ) ) {
				return (string) $value['color'];
			}
			if ( isset( $value['rgba'] ) ) {
				return (string) $value['rgba'];
			}
			return '';
		}
		return (string) $value;
	}
}
