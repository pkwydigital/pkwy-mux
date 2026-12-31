<?php
/**
 * The background randomizer ships inside the plugin, and stays out of the way
 * while the old standalone plugin is still active.
 */

require_once __DIR__ . '/bootstrap.php';
define( 'PKWY_MUX_DIR', dirname( __DIR__ ) . '/' );
define( 'PKWY_MUX_URL', 'https://example.test/wp-content/plugins/pkwy-mux/' );
define( 'PKWY_MUX_VERSION', '9.9.9' );
$GLOBALS['hooked'] = array();
function add_action( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['hooked'][] = $h; }
function add_filter( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['hooked'][] = $h; }
$GLOBALS['scripts'] = array();
function wp_script_is( $h, $s = '' ) { return isset( $GLOBALS['scripts'][ $h ] ); }
function wp_register_script( $h, $src, $deps, $ver, $footer ) { $GLOBALS['scripts'][ $h ] = array( $src, $deps, $ver ); }
require_once __DIR__ . '/../includes/class-plugin.php';

use PKWY_MUX\Plugin;

if ( isset( $argv[1] ) && 'standalone' === $argv[1] ) {
	define( 'PKWY_MUX_RAND_VERSION', '0.1.3' );
	Plugin::boot_randomizer();
	echo json_encode( array( class_exists( 'PKWY_MUX_RAND\\VC_Extensions', false ), $GLOBALS['hooked'] ) );
	exit;
}

$out = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' standalone' );
pkwy_mux_assert( 'standalone active: nothing loaded, only the notice', json_decode( (string) $out, true ), array( false, array( 'admin_notices' ) ) );

Plugin::boot_randomizer();
pkwy_mux_assert( 'standalone absent: built-in copy loaded', class_exists( 'PKWY_MUX_RAND\\VC_Extensions', false ), true );
pkwy_mux_assert( 'it hooks the row output', in_array( 'do_shortcode_tag', $GLOBALS['hooked'], true ), true );
\PKWY_MUX_RAND\Plugin::instance()->register_public_assets();
$s = $GLOBALS['scripts']['pkwy-mux-randomizer'];
pkwy_mux_assert( 'script comes from this plugin', $s, array( PKWY_MUX_URL . 'public/js/randomizer.js', array( 'pkwy-mux-public' ), '9.9.9' ) );
pkwy_mux_assert( 'and the file exists', is_file( PKWY_MUX_DIR . 'public/js/randomizer.js' ), true );
pkwy_mux_assert( 'same field name, so saved rows keep working', \PKWY_MUX_RAND\VC_Extensions::PARAM_NAME, 'pkwy_mux_stream_pool' );

pkwy_mux_results();
