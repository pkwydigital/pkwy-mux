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
// Posts by id: array( 'type' =>, 'title' =>, 'meta' => array() ). Suites that need only one stream leave it empty.
$GLOBALS['pkwy_mux_posts'] = array();
function get_post_type( $id ) {
	if ( ! $GLOBALS['pkwy_mux_posts'] ) { return PKWY_MUX_CPT_STREAM; }
	return isset( $GLOBALS['pkwy_mux_posts'][ $id ] ) ? $GLOBALS['pkwy_mux_posts'][ $id ]['type'] : false;
}
function get_the_title( $id = 0 ) {
	if ( ! $GLOBALS['pkwy_mux_posts'] ) { return 'Welcome'; }
	return isset( $GLOBALS['pkwy_mux_posts'][ $id ] ) ? $GLOBALS['pkwy_mux_posts'][ $id ]['title'] : '';
}
function get_post_meta( $id, $k, $single = false ) {
	$meta = $GLOBALS['pkwy_mux_posts'] ? ( isset( $GLOBALS['pkwy_mux_posts'][ $id ] ) ? $GLOBALS['pkwy_mux_posts'][ $id ]['meta'] : array() ) : $GLOBALS['pkwy_mux_meta'];
	return isset( $meta[ $k ] ) ? $meta[ $k ] : '';
}

// Hooks. add_filter()/add_action() live in hooks.php.
$GLOBALS['pkwy_mux_hooks'] = array();
function apply_filters( $h, $v, ...$rest ) {
	foreach ( isset( $GLOBALS['pkwy_mux_hooks'][ $h ] ) ? $GLOBALS['pkwy_mux_hooks'][ $h ] : array() as $at ) {
		foreach ( $at as $cb ) { $v = call_user_func_array( $cb[0], array_slice( array_merge( array( $v ), $rest ), 0, $cb[1] ) ); }
	}
	return $v;
}
function do_action( $h, ...$args ) {
	foreach ( isset( $GLOBALS['pkwy_mux_hooks'][ $h ] ) ? $GLOBALS['pkwy_mux_hooks'][ $h ] : array() as $at ) {
		foreach ( $at as $cb ) { call_user_func_array( $cb[0], array_slice( $args, 0, $cb[1] ) ); }
	}
}

// Users and permissions: 'caps' are plain capabilities, 'own' the post ids the user may edit.
$GLOBALS['pkwy_mux_user'] = array( 'caps' => array(), 'own' => array() );
function current_user_can( $cap, $id = 0 ) {
	if ( 'edit_post' === $cap ) { return in_array( (int) $id, $GLOBALS['pkwy_mux_user']['own'], true ); }
	return in_array( $cap, $GLOBALS['pkwy_mux_user']['caps'], true );
}
function is_user_logged_in() { return (bool) $GLOBALS['pkwy_mux_user']['caps']; }

$GLOBALS['pkwy_mux_writes'] = 0;
function update_option( $n, $v, $a = null ) { $GLOBALS['pkwy_mux_options'][ $n ] = $v; $GLOBALS['pkwy_mux_writes']++; return true; }
$GLOBALS['pkwy_mux_transients'] = array();
function get_transient( $n ) { return isset( $GLOBALS['pkwy_mux_transients'][ $n ] ) ? $GLOBALS['pkwy_mux_transients'][ $n ] : false; }
function set_transient( $n, $v, $ttl = 0 ) { $GLOBALS['pkwy_mux_transients'][ $n ] = $v; return true; }

class WP_Error {
	public $code; public $data;
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->data = $data; }
}
class WP_REST_Response {
	public $data; public $status;
	public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
}
class WP_REST_Request {
	private $params; private $body; private $headers;
	public function __construct( $params = array(), $body = '', $headers = array() ) { $this->params = $params; $this->body = $body; $this->headers = $headers; }
	public function get_param( $k ) { return isset( $this->params[ $k ] ) ? $this->params[ $k ] : null; }
	public function get_header( $k ) { return isset( $this->headers[ $k ] ) ? $this->headers[ $k ] : null; }
	public function get_body() { return $this->body; }
}
