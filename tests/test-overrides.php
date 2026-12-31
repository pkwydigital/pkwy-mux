<?php
/** A theme or plugin can replace the seven rendering functions, whenever it loads. */
require_once __DIR__ . '/site.php';

use PKWY_MUX\Render;
use PKWY_MUX\Shortcode;
use PKWY_MUX\Transcript;

$names = array( 'pkwy_mux_render_player', 'pkwy_mux_render_lightbox', 'pkwy_mux_render_inline_player', 'pkwy_mux_render_playlist', 'pkwy_mux_render_transcript', 'pkwy_mux_background_video_html', 'pkwy_mux_get_poster_url' );

foreach ( $names as $n ) { pkwy_mux_assert( "{$n}: name left free for the site", function_exists( $n ), false ); }
pkwy_mux_assert( 'built-in player used', substr_count( Render::stream( 10 ), '<mux-player' ), 1 );
pkwy_mux_assert( 'built-in player, few arguments', substr_count( Render::default_player( 10, 'pbPlainsimple', 'video' ), '<mux-player' ), 1 );
pkwy_mux_assert( 'built-in poster, few arguments', Render::default_poster_url( 11 ), 'https://example.test/img-901.jpg?a=1&b=2' );
pkwy_mux_assert( 'built-in playlist, few arguments', substr_count( Shortcode::default_playlist( 20 ), '<li ' ), 3 );
pkwy_mux_assert( 'built-in transcript, few arguments', substr_count( Transcript::default_html( 13 ), '<p>Words.</p>' ), 1 );

// A theme's functions.php, with no function_exists guard of its own.
eval( '
function pkwy_mux_render_player( $id, $pb, $type, $args ) { return "[player $id $pb $type {$args["display"]}]"; }
function pkwy_mux_render_lightbox( $id, $pb, $type, $args ) { return "[box $id]" . \PKWY_MUX\Render::default_lightbox( $id, $pb, $type, $args ); }
function pkwy_mux_render_inline_player( $id, $pb, $type, $args ) { return null; }
function pkwy_mux_render_playlist( $id, $items, $atts ) { return "[list $id " . count( $items ) . " {$atts["columns"]}]"; }
function pkwy_mux_render_transcript( $id, $html, $args ) { return "[text $id $html {$args["style"]}]"; }
function pkwy_mux_background_video_html( $attrs, $context ) { return "[bg {$attrs["class"]} {$context["type"]}]"; }
function pkwy_mux_get_poster_url( $id, $pb, $args ) { return "https://example.test/mine-$id.jpg"; }
' );

pkwy_mux_assert( 'player', Render::stream( 10 ), '[player 10 pbPlainsimple video video]' );
pkwy_mux_assert( 'lightbox can wrap the built-in', substr_count( Render::stream( 10, array( 'display' => 'salient_lightbox' ) ), '[box 10]<div class="pkwy-mux pkwy-mux--lightbox">' ), 1 );
pkwy_mux_assert( 'inline returning nothing prints nothing', Render::stream( 10, array( 'display' => 'inline_self_hosted' ) ), '' );
pkwy_mux_assert( 'playlist', Shortcode::render_playlist( array( 'id' => '20', 'columns' => '3' ) ), '[list 20 3 3]' );
pkwy_mux_assert( 'transcript', Transcript::render( 13 ), '[text 13 <p>Words.</p> link]' );
$ext = new \PKWY_MUX\VC_Salient_Extensions();
pkwy_mux_assert( 'row background', substr_count( $ext->filter_shortcode_output( '<div class="vc_row">x</div>', 'vc_row', array( 'pkwy_mux_stream' => '10' ), array() ), '[bg nectar-video-bg pkwy-mux-bg row]' ), 1 );
pkwy_mux_assert( 'random pool', substr_count( ( new \PKWY_MUX_RAND\VC_Extensions() )->inject_pool( '<div class="vc_row">x</div>', 'vc_row', array( 'pkwy_mux_stream_pool' => '10' ), array() ), '[bg nectar-video-bg pkwy-mux-bg random_pool]' ), 1 );
pkwy_mux_assert( 'poster, page header and slide', substr_count( pkwy_mux_test_footer( 30 ), 'mine-1' ), 2 );
add_filter( 'pkwy_mux_stream_html', function ( $h ) { return "<i>{$h}</i>"; } );
pkwy_mux_assert( 'filters still run on an override', Render::stream( 10 ), '<i>[player 10 pbPlainsimple video video]</i>' );

pkwy_mux_results();
