<?php
/**
 * The extension points: filters that tolerate a careless callback, functions a
 * theme or plugin may replace, and attribute lists escaped after filtering.
 * Reference for site developers: HOOKS.md.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Extend {

	/**
	 * apply_filters() for a string or an array. A callback that returns another
	 * type (usually because it forgot to return) leaves the value as it was.
	 */
	public static function filter( $hook, $value, ...$args ) {
		$new = apply_filters( $hook, $value, ...$args );
		return gettype( $new ) === gettype( $value ) ? $new : $value;
	}

	/**
	 * Run a replaceable function: the site's own if it declared one, else the
	 * built-in. The plugin never declares these names itself. If it did, a
	 * plugin declaring one would hit a fatal "Cannot redeclare" on activation.
	 *
	 * @return string
	 */
	public static function call( $function, array $args, $builtin ) {
		$out = call_user_func_array( function_exists( $function ) ? $function : $builtin, $args );
		return is_scalar( $out ) ? (string) $out : '';
	}

	/**
	 * Print array( name => value ) as HTML attributes. True prints the bare
	 * name; false and null leave the attribute out.
	 *
	 * @param string[] $urls Names whose value is escaped as a URL.
	 */
	public static function attributes( array $attributes, array $urls = array() ) {
		$out = array();
		foreach ( $attributes as $name => $value ) {
			if ( ! preg_match( '/^[a-z_:][a-z0-9_:.\-]*$/i', (string) $name ) || false === $value || ! is_scalar( $value ) ) {
				continue;
			}
			if ( true === $value ) {
				$out[] = $name;
				continue;
			}
			$out[] = $name . '="' . ( in_array( $name, $urls, true ) ? esc_url( $value ) : esc_attr( (string) $value ) ) . '"';
		}
		return implode( ' ', $out );
	}
}
