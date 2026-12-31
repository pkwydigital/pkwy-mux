<?php
/**
 * add_filter()/add_action() for suites that hook things. Kept apart from
 * bootstrap.php because updater.php checks whether add_filter() exists.
 */
$GLOBALS['hooked'] = array();
function add_filter( $h, $c, $p = 10, $a = 1 ) {
	$GLOBALS['hooked'][] = $h;
	$GLOBALS['pkwy_mux_hooks'][ $h ][ $p ][] = array( $c, $a );
	ksort( $GLOBALS['pkwy_mux_hooks'][ $h ] );
	return true;
}
function add_action( $h, $c, $p = 10, $a = 1 ) { return add_filter( $h, $c, $p, $a ); }
