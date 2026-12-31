<?php
/** With nothing hooked, every surface renders as v0.13.6 did, apart from the two poster fixes noted in render-all.php. */
require_once __DIR__ . '/render-all.php';
$want = json_decode( file_get_contents( __DIR__ . '/golden.json' ), true );
$got  = pkwy_mux_test_render_all();
pkwy_mux_assert( 'same list of surfaces', array_keys( $got ), array_keys( $want ) );
foreach ( $want as $name => $html ) { pkwy_mux_assert( $name, $got[ $name ], $html ); }
pkwy_mux_results();
