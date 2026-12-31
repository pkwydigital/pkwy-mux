<?php
/** Every filter changes what it says it changes, and a careless callback cannot break the page. */
require_once __DIR__ . '/site.php';

use PKWY_MUX\Render;
use PKWY_MUX\Shortcode;
use PKWY_MUX\Templates;
use PKWY_MUX\Transcript;

function has( $label, $html, $needle, $n = 1 ) { pkwy_mux_assert( $label, substr_count( $html, $needle ), $n ); }
function on( $hook, $cb, $args = 1 ) { pkwy_mux_test_reset(); add_filter( $hook, $cb, 10, $args ); }
function row( $attr, $tag = 'vc_row', $html = '<div class="vc_row">x</div>' ) { return ( new \PKWY_MUX\VC_Salient_Extensions() )->filter_shortcode_output( $html, $tag, $attr, array() ); }
function pool( $ids ) { return ( new \PKWY_MUX_RAND\VC_Extensions() )->inject_pool( '<div class="vc_row">x</div>', 'vc_row', array( 'pkwy_mux_stream_pool' => $ids ), array() ); }

// --- player ----------------------------------------------------------------
on( 'pkwy_mux_render_args', function ( $a, $id ) { $a['accent_color'] = '#c8102e'; $a['class'] = "s{$id}"; return $a; }, 2 );
$h = Render::stream( 10 );
has( 'render_args: color', $h, '--media-accent-color:#c8102e' );
has( 'render_args: gets the stream id', $h, ' s10"' );
on( 'pkwy_mux_render_args', function () { return array( 'loop' => true ); } );
has( 'render_args: a partial array is completed', Render::stream( 10 ), ' loop ' );
on( 'pkwy_mux_render_args', function () { return array( 'display' => 'audio' ); } );
has( 'render_args: can change the display', Render::stream( 10 ), 'pkwy-mux--audio' );

on( 'pkwy_mux_player_attributes', function ( $a ) { $a['data-x'] = '"><script>'; $a['playsinline'] = true; $a['stream-type'] = null; unset( $a['playbackrates'] ); $a['bad name="'] = 'y'; $a['poster'] = 'https://example.test/a.jpg?a=1&b=2'; return $a; } );
$h = Render::stream( 10 );
has( 'player_attributes: values are escaped', $h, 'data-x="&quot;&gt;&lt;script&gt;"' );
has( 'player_attributes: true prints the bare name', $h, ' playsinline' );
has( 'player_attributes: null and unset leave it out', $h, 'stream-type', 0 );
has( 'player_attributes: removed', $h, 'playbackrates', 0 );
has( 'player_attributes: broken names are dropped', $h, 'bad name', 0 );
has( 'player_attributes: urls escaped as urls', $h, 'poster="https://example.test/a.jpg?a=1&#038;b=2"' );

on( 'pkwy_mux_player_classes', function ( $c, $id, $args ) { $c[] = 'as-' . $args['display']; return $c; }, 3 );
foreach ( array( 'video', 'audio', 'salient_lightbox', 'inline_self_hosted' ) as $d ) { has( "player_classes: {$d}", Render::stream( 10, array( 'display' => $d ) ), "as-{$d}" ); }

on( 'pkwy_mux_stream_html', function ( $h, $id, $args ) { return "<figure>{$h}</figure>{$id}{$args['display']}"; }, 3 );
has( 'stream_html', Render::stream( 10 ), '</figure>10video' );
pkwy_mux_assert( 'stream_html: not run when there is nothing to show', Render::stream( 15 ), '' );
on( 'pkwy_mux_lightbox_html', function ( $h ) { return "[L]{$h}"; } );
has( 'lightbox_html', Render::stream( 10, array( 'display' => 'salient_lightbox' ) ), '[L]' );
has( 'lightbox_html: not for a plain player', Render::stream( 10 ), '[L]', 0 );
has( 'lightbox_html: Salient lightbox element', row( array( 'pkwy_mux_stream' => '10' ), 'nectar_video_lightbox', '<a class="nectar_video_lightbox" href="#">x</a>' ), '[L]' );
on( 'pkwy_mux_download_link', function ( $h, $id, $url, $type ) { return "[D {$id} {$url} {$type}]"; }, 4 );
has( 'download_link', Render::stream( 14 ), '[D 14 https://stream.mux.com/pbDownload/high.mp4 video]' );
has( 'download_link: not offered, not filtered', Render::stream( 10 ), '[D', 0 );
on( 'pkwy_mux_portfolio_popup_html', function ( $h, $id, $post, $style ) { return "[P {$id} {$post->ID} {$style}]"; }, 4 );
pkwy_mux_assert( 'portfolio_popup_html', nectar_portfolio_video_popup_link( get_post( 50 ), '2', '', '' ), '[P 10 50 2]' );

// --- posters: one filter reaches every place -------------------------------
$poster = function ( $u, $id, $args ) { return "https://example.test/{$args['context']}-{$id}.jpg"; };
on( 'pkwy_mux_poster_url', $poster, 3 );
has( 'poster_url: player', Render::stream( 10 ), 'poster="https://example.test/player-10.jpg"' );
has( 'poster_url: lightbox preview', Render::stream( 10, array( 'display' => 'salient_lightbox', 'play_button_style' => 'play_button_2' ) ), 'src="https://example.test/lightbox_preview-10.jpg"' );
has( 'poster_url: row', row( array( 'pkwy_mux_stream' => '10' ) ), 'poster="https://example.test/background-10.jpg"' );
has( 'poster_url: random pool', pool( '10,11' ), 'poster="https://example.test/background-10.jpg"' );
$foot = pkwy_mux_test_footer( 30 );
has( 'poster_url: page header', $foot, 'background-11.jpg' );
has( 'poster_url: slide', $foot, 'background-12.jpg' );
has( 'poster_url: archive', pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/archive-pkwy_stream.php', array( 10, 12 ) ), "url('https://example.test/archive-1", 2 );
has( 'poster_url: playlist archive', pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/archive-pkwy_stream_playlist.php', array( 20 ) ), "url('https://example.test/archive-10.jpg')" );
on( 'pkwy_mux_thumbnail_args', function ( $a, $pb ) { return array( 'width' => 640, 'time' => 'pbPlainsimple' === $pb ? 9 : 1 ); }, 2 );
pkwy_mux_assert( 'thumbnail_args', Render::mux_thumbnail_url( 'pbPlainsimple' ), 'https://image.mux.com/pbPlainsimple/thumbnail.webp?width=640&time=9' );

// --- posters: which picture ------------------------------------------------
pkwy_mux_test_reset();
$h = pool( '13,15,14,10' );
has( 'pool poster: from the first video, not the audio before it', $h, 'poster="https://image.mux.com/pbDownload/' );
has( 'pool poster: no picture asked of an audio stream', $h, 'image.mux.com/pbSound', 0 );
$GLOBALS['pkwy_mux_posts'][12]['meta']['pkwy_stream_poster'] = '903'; // a featured image and a custom poster
$h = pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/archive-pkwy_stream.php', array( 10, 11, 12 ) );
has( 'archive: custom poster', $h, "url('https://example.test/img-901.jpg" );
has( 'archive: custom poster beats the featured image', $h, "url('https://example.test/img-903.jpg" );
has( 'archive: a video frame when there is neither', $h, "url('https://image.mux.com/pbPlainsimple/thumbnail.webp?width=800" );

// --- backgrounds -----------------------------------------------------------
on( 'pkwy_mux_background_stream_id', function ( $id, $where, $what ) { return 'page_header' === $where && 31 === $what ? 10 : $id; }, 3 );
has( 'background_stream_id: page with none set', pkwy_mux_test_footer( 31 ), '"playback_id":"pbPlainsimple"' );
has( 'background_stream_id: other pages keep theirs', pkwy_mux_test_footer( 30 ), 'pbCustomposter' );
on( 'pkwy_mux_background_stream_id', function ( $id, $where ) { return 'vc_row' === $where ? 11 : 0; }, 2 );
has( 'background_stream_id: row', row( array( 'pkwy_mux_stream' => '10' ) ), 'data-pkwy-mux-playback="pbCustomposter"' );
has( 'background_stream_id: row with none set', row( array() ), 'data-pkwy-mux-playback="pbCustomposter"' );
has( 'background_stream_id: row with no attributes at all', row( '' ), 'data-pkwy-mux-playback="pbCustomposter"' );
pkwy_mux_assert( 'background_stream_id: 0 removes it', pkwy_mux_test_footer( 30 ), '' );
pkwy_mux_assert( 'background_stream_id: other shortcodes untouched', row( array(), 'vc_column', 'x' ), 'x' );
foreach ( array( 13 => 'audio', 15 => 'not ready', 31 => 'not a stream', 999 => 'missing' ) as $bad => $why ) {
	on( 'pkwy_mux_background_stream_id', function () use ( $bad ) { return $bad; } );
	has( "background_stream_id: {$why} is ignored in a row", row( array() ), '<video', 0 );
	pkwy_mux_assert( "background_stream_id: {$why} is ignored on a page", pkwy_mux_test_footer( 30 ), '' );
}
$attrs = function ( $a, $ctx ) { $a['data-type'] = $ctx['type'] . $ctx['stream_id']; $a['data-odd'] = 'a$1b\\1'; $a['loop'] = false; return $a; };
on( 'pkwy_mux_background_attributes', $attrs, 2 );
foreach ( array( '<div class="vc_row">x</div>', '<div class="vc_row"><video class="nectar-video-bg"></video></div>' ) as $html ) {
	$h = row( array( 'pkwy_mux_stream' => '10' ), 'vc_row', $html );
	has( 'background_attributes: row', $h, 'data-type="row10"' );
	has( 'background_attributes: printed as written', $h, 'data-odd="a$1b\\1"' );
	has( 'background_attributes: false leaves it out', $h, ' loop', 0 );
}
has( 'background_attributes: pool', pool( '10,11' ), 'data-type="random_pool0"' );
on( 'pkwy_mux_background_targets', function ( $t ) { $t[0]['selectors'] = array( '#hero' ); return $t; } );
has( 'background_targets', pkwy_mux_test_footer( 30 ), '["#hero"]' );
on( 'pkwy_mux_random_pool', function ( $ids ) { return array( 12, '14', 13, 'junk' ); } );
$h = pool( '10' );
has( 'random_pool: replaced', $h, 'pbFeaturedimage' );
has( 'random_pool: text ids work', $h, '&quot;pbDownload&quot;' );
has( 'random_pool: audio left out', $h, 'pbSound', 0 );

// --- playlists and transcripts ---------------------------------------------
$pl = function ( $layout = 'vertical' ) { return Shortcode::render_playlist( array( 'id' => '20', 'layout' => $layout ) ); };
on( 'pkwy_mux_playlist_items', function ( $items, $id ) { $items = array_reverse( $items ); $items[0]['title'] = "First of {$id}"; $items[] = array( 'stream_id' => 11 ); $items[] = 'junk'; return $items; }, 2 );
$h = $pl();
pkwy_mux_assert( 'playlist_items: reordered', strpos( $h, 'pbDownload' ) < strpos( $h, 'pbPlainsimple' ), true );
has( 'playlist_items: renamed', $h, 'First of 20</h4>' );
has( 'playlist_items: a bare stream id is enough', $h, 'Custom poster</h4>' );
has( 'playlist_items: junk dropped', $h, '<li ', 4 );
has( 'playlist_items: carousel dots follow', $pl( 'carousel' ), 'data-pkwy-mux-dot=', 4 );
has( 'playlist_items: the playlist page follows', pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/single-pkwy_stream_playlist.php', array( 20 ) ), 'First of 20</a>' );
on( 'pkwy_mux_playlist_items', function ( $items ) { return array( array( 'stream_id' => 10 ) ); } );
has( 'playlist_items: can fill an empty playlist', Shortcode::render_playlist( array( 'id' => '21' ) ), '<li ' );
on( 'pkwy_mux_playlist_item_html', function ( $h, $item, $id ) { return "<li>{$id}-{$item['stream_id']}</li>"; }, 3 );
has( 'playlist_item_html', $pl(), '<li>20-10</li><li>20-13</li><li>20-14</li>' );
has( 'playlist_item_html: playlist page', pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/single-pkwy_stream_playlist.php', array( 20 ) ), '<li>20-13</li>' );
on( 'pkwy_mux_playlist_html', function ( $h, $id, $items, $atts ) { return "[{$id} " . count( $items ) . " {$atts['layout']}]"; }, 4 );
pkwy_mux_assert( 'playlist_html', $pl( 'grid' ), '[20 3 grid]' );

on( 'pkwy_mux_transcript_args', function ( $a, $id ) { return array_merge( $a, array( 'heading_tag' => 'h2', 'heading' => "Text {$id}", 'close_text' => 'Hide', 'link_text' => 'Read' ) ); }, 2 );
$h = Transcript::render( 13 );
has( 'transcript_args: heading', $h, '<h2 class="pkwy-mux-transcript-title">Text 13</h2>' );
has( 'transcript_args: region name follows', $h, 'aria-label="Text 13"' );
has( 'transcript_args: close', $h, '>Hide</button>' );
has( 'transcript_args: link', $h, '>Read</span>' );
on( 'pkwy_mux_transcript_args', function ( $a ) { $a['show_title'] = false; $a['heading_tag'] = 'script'; return $a; } );
has( 'transcript_args: heading off', Transcript::render( 13 ), 'pkwy-mux-transcript-title', 0 );
on( 'pkwy_mux_transcript_args', function ( $a ) { $a['heading_tag'] = 'script'; return $a; } );
has( 'transcript_args: only h2 to h6', Transcript::render( 13 ), '<h3 ' );
on( 'pkwy_mux_transcript_html', function ( $h, $id ) { return "[T{$id}]"; }, 2 );
pkwy_mux_assert( 'transcript_html', Transcript::render( 13 ), '[T13]' );

// --- templates and post types ----------------------------------------------
function chosen( $view, $id ) {
	$GLOBALS['pkwy_mux_view'] = $view; $GLOBALS['pkwy_mux_current'] = $id; Templates::$custom_single_active = false;
	return array( Templates::override_archive( Templates::override_single( 'theme.php' ) ), Templates::$custom_single_active );
}
$own = PKWY_MUX_DIR . 'templates/';
pkwy_mux_test_reset();
pkwy_mux_assert( 'templates: single', chosen( 'single', 10 ), array( $own . 'single-pkwy_stream.php', true ) );
pkwy_mux_assert( 'templates: playlist', chosen( 'single', 20 ), array( $own . 'single-pkwy_stream_playlist.php', true ) );
pkwy_mux_assert( 'templates: archive', chosen( 'archive:pkwy_stream', 0 ), array( $own . 'archive-pkwy_stream.php', false ) );
pkwy_mux_assert( 'templates: other pages', chosen( 'single', 30 ), array( 'theme.php', false ) );
on( 'pkwy_mux_template_path', function ( $p, $type, $kind ) { return "single" === $kind && PKWY_MUX_CPT_STREAM === $type ? __FILE__ : $p; }, 3 );
pkwy_mux_assert( 'template_path: replaced', chosen( 'single', 10 ), array( __FILE__, true ) );
pkwy_mux_assert( 'template_path: others alone', chosen( 'single', 20 ), array( $own . 'single-pkwy_stream_playlist.php', true ) );
on( 'pkwy_mux_template_path', function () { return ''; } );
pkwy_mux_assert( 'template_path: empty means the theme\'s own', chosen( 'single', 10 ), array( 'theme.php', false ) );
on( 'pkwy_mux_template_path', function () { return '/no/such.php'; } );
pkwy_mux_assert( 'template_path: a missing file is ignored', chosen( 'single', 10 ), array( $own . 'single-pkwy_stream.php', true ) );

pkwy_mux_test_reset();
foreach ( array( 'title', 'player', 'body', 'archive_card' ) as $part ) {
	foreach ( array( 'before', 'after' ) as $when ) { add_action( "pkwy_mux_{$when}_{$part}", function ( $id, $type ) use ( $when, $part ) { echo "[{$when} {$part} {$id} {$type}]"; }, 10, 2 ); }
}
foreach ( array( 'pkwy_stream' => 10, 'pkwy_stream_playlist' => 20 ) as $type => $id ) {
	preg_match_all( '/\[(?:before|after)[^\]]+\]/', pkwy_mux_test_page( "{$own}single-{$type}.php", array( $id ) ), $m );
	pkwy_mux_assert( "{$type} page actions", $m[0], array( "[before title {$id} {$type}]", "[after title {$id} {$type}]", "[before player {$id} {$type}]", "[after player {$id} {$type}]", "[before body {$id} {$type}]", "[after body {$id} {$type}]" ) );
	preg_match_all( '/\[(?:before|after)[^\]]+\]/', pkwy_mux_test_page( "{$own}archive-{$type}.php", array( $id ) ), $m );
	pkwy_mux_assert( "{$type} archive actions", $m[0], array( "[before archive_card {$id} {$type}]", "[after archive_card {$id} {$type}]" ) );
}

$GLOBALS['types'] = array();
function register_post_type( $t, $a ) { $GLOBALS['types'][ $t ] = $a; }
function register_taxonomy( $t, $o, $a ) {}
on( 'pkwy_mux_stream_post_type_args', function ( $a ) { $a['rewrite']['slug'] = 'watch'; return $a; } );
add_filter( 'pkwy_mux_playlist_post_type_args', function () { return null; } );
\PKWY_MUX\CPT_Stream::register(); \PKWY_MUX\CPT_Stream_Playlist::register();
pkwy_mux_assert( 'stream_post_type_args', $GLOBALS['types']['pkwy_stream']['rewrite']['slug'], 'watch' );
pkwy_mux_assert( 'playlist_post_type_args: a bad return is ignored', $GLOBALS['types']['pkwy_stream_playlist']['rewrite']['slug'], 'playlists' );

// --- a callback that forgets to return -------------------------------------
$plain = array( Render::stream( 10 ), $pl(), Transcript::render( 13 ), pkwy_mux_test_footer( 30 ), row( array( 'pkwy_mux_stream' => '10' ) ), pool( '10,11' ) );
pkwy_mux_test_reset();
foreach ( array( 'render_args', 'player_attributes', 'player_classes', 'stream_html', 'poster_url', 'thumbnail_args', 'background_attributes', 'background_targets', 'random_pool', 'playlist_items', 'playlist_item_html', 'playlist_html', 'transcript_args', 'transcript_html' ) as $h ) { add_filter( "pkwy_mux_{$h}", function () {} ); }
$strip = function ( $x ) { return preg_replace( '/transcript-13-\d+/', '', $x ); };
pkwy_mux_assert( 'null from every filter changes nothing', array_map( $strip, array( Render::stream( 10 ), $pl(), Transcript::render( 13 ), pkwy_mux_test_footer( 30 ), row( array( 'pkwy_mux_stream' => '10' ) ), pool( '10,11' ) ) ), array_map( $strip, $plain ) );

pkwy_mux_results();
