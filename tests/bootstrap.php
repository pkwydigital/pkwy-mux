<?php
/**
 * Minimal harness. Stubs the WordPress functions the tested code touches, so
 * suites run from a terminal with no WordPress and no database.
 */

define( 'ABSPATH', __DIR__ );
define( 'PKWY_MUX_OPT_KEY', 'pkwy_mux_settings' );
define( 'PKWY_MUX_CPT_STREAM', 'pkwy_stream' );
define( 'PKWY_MUX_META_DURATION', '_pkwy_mux_duration' );

$GLOBALS['pkwy_mux_tests']   = array( 'pass' => 0, 'fail' => 0 );
$GLOBALS['pkwy_mux_options'] = array();
$GLOBALS['pkwy_mux_meta']    = array();

function pkwy_mux_assert( $label, $actual, $expected ) {
	if ( $actual === $expected ) {
		$GLOBALS['pkwy_mux_tests']['pass']++;
		return;
	}
	$GLOBALS['pkwy_mux_tests']['fail']++;
	echo "FAIL: {$label}\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}

function pkwy_mux_results() {
	$r = $GLOBALS['pkwy_mux_tests'];
	echo "{$r['pass']} passed, {$r['fail']} failed\n";
	exit( $r['fail'] > 0 ? 1 : 0 );
}

function __( $t, $d = '' ) { return $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = '' ) { return esc_html( $t ); }
function wp_kses_post( $html ) { return $html; }
function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
function wpautop( $t ) { return $t; }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function wp_unslash( $v ) { return $v; }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }
function get_option( $n, $d = false ) { return isset( $GLOBALS['pkwy_mux_options'][ $n ] ) ? $GLOBALS['pkwy_mux_options'][ $n ] : $d; }
function get_post_type( $id ) { return PKWY_MUX_CPT_STREAM; }
function get_the_title( $id ) { return 'Welcome'; }
function get_post_meta( $id, $k, $single = false ) { return isset( $GLOBALS['pkwy_mux_meta'][ $k ] ) ? $GLOBALS['pkwy_mux_meta'][ $k ] : ''; }
