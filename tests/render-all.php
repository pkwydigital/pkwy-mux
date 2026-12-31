<?php
/**
 * Renders every front-end surface on the pretend site and prints it as JSON.
 * tests/golden.json is this output from v0.13.6:
 *   PKWY_MUX_TEST_DIR=<a v0.13.6 checkout> php tests/render-all.php > tests/golden.json
 * except five entries updated for two poster fixes in 0.14.0: 'archive' and the four 'pool 13,10'.
 */
require_once __DIR__ . '/site.php';

use PKWY_MUX\Render;
use PKWY_MUX\Shortcode;
use PKWY_MUX\Transcript;

function pkwy_mux_test_render_all() {
	$out  = array();
	$sets = array(
		'defaults' => array(),
		'loaded'   => array( 'autoplay' => true, 'loop' => true, 'captions' => false, 'class' => 'my-class', 'aspect_ratio' => '4:3', 'primary_color' => '#123456', 'accent_color' => 'red', 'max_resolution' => '720p', 'min_resolution' => '480p', 'poster' => 'https://example.test/p.jpg?x=1&y=2', 'border_radius' => '10px', 'box_shadow' => 'small', 'link_text' => 'Watch', 'play_button_style' => 'play_button_2', 'preview_image' => '905' ),
		'text'     => array( 'play_button_style' => 'play_button_with_text', 'link_text' => 'Go' ),
	);
	foreach ( array( 10, 11, 12, 13, 14, 15, 99, 'custom-poster' ) as $id ) {
		foreach ( array( 'auto', 'video', 'audio', 'salient_lightbox', 'inline_self_hosted', 'nonsense' ) as $display ) {
			foreach ( $sets as $name => $args ) {
				$out[ "stream {$id} {$display} {$name}" ] = Render::stream( $id, array_merge( $args, array( 'display' => $display ) ) );
			}
		}
	}
	$GLOBALS['pkwy_mux_user'] = array( 'caps' => array( 'edit_posts' ), 'own' => array( 15 ) );
	$out['editor: missing']   = Render::stream( 99 );
	$out['editor: waiting']   = Render::stream( 15 );
	$GLOBALS['pkwy_mux_user'] = array( 'caps' => array(), 'own' => array() );

	foreach ( array( 'vertical', 'grid', 'carousel', 'nonsense' ) as $layout ) {
		$out[ "playlist {$layout}" ] = Shortcode::render_playlist( array( 'id' => '20', 'layout' => $layout, 'class' => 'x', 'loop' => 'true' ) );
	}
	$out['playlist carousel bare'] = Shortcode::render_playlist( array( 'id' => 'mixed-list', 'layout' => 'carousel', 'show_arrows' => 'false', 'show_dots' => 'no', 'item_min' => '9' ) );
	$out['playlist empty']         = Shortcode::render_playlist( array( 'id' => '21' ) );
	$out['shortcode']              = Shortcode::render_stream( array( 'id' => '10', 'muted' => 'yes' ) );

	$out['transcript link']   = Transcript::render( 13 );
	$out['transcript chrome'] = Transcript::render( 13, array( 'style' => 'chrome', 'class' => 'c', 'link_text' => 'Read "it"' ) );
	$out['transcript none']   = Transcript::render( 10 );

	$rows = array(
		'vc_row'                => array( '<div class="vc_row wpb_row"><p>x</p></div>', '<div class="vc_row"><video class="nectar-video-bg a"><source src="a.mp4"></video></div>' ),
		'full_width_section'    => array( '<div class="full-width-section">x</div>', '<b>odd</b>' ),
		'vc_section'            => array( '<section class="vc_section">x</section>' ),
		'nectar_video_lightbox' => array( '<a class="nectar_video_lightbox pp" href="https://x.test">p</a>' ),
	);
	$ext  = new \PKWY_MUX\VC_Salient_Extensions();
	$rand = new \PKWY_MUX_RAND\VC_Extensions();
	foreach ( $rows as $tag => $htmls ) {
		foreach ( $htmls as $i => $html ) {
			foreach ( array( 10, 11, 12, 13, 15 ) as $id ) {
				$out[ "{$tag} {$i} {$id}" ] = $ext->filter_shortcode_output( $html, $tag, array( 'pkwy_mux_stream' => (string) $id ), array() );
			}
			$out[ "{$tag} {$i} res" ]  = $ext->filter_shortcode_output( $html, $tag, array( 'pkwy_mux_stream' => '10', 'pkwy_mux_max_resolution' => '540p' ), array() );
			$out[ "{$tag} {$i} none" ] = $ext->filter_shortcode_output( $html, $tag, array(), array() );
			foreach ( array( '10,11', '11,14', '12', '13,10', '15,13', '' ) as $pool ) {
				$out[ "{$tag} {$i} pool {$pool}" ] = $rand->inject_pool( $html, $tag, array( 'pkwy_mux_stream_pool' => $pool ), array() );
			}
		}
	}

	$out['page backgrounds']    = pkwy_mux_test_footer( 30 );
	$out['no page backgrounds'] = pkwy_mux_test_footer( 31 );
	$out['portfolio 1']         = nectar_portfolio_video_popup_link( get_post( 50 ), '1', '', '' );
	$out['portfolio 2']         = nectar_portfolio_video_popup_link( get_post( 50 ), '2', '', '' );
	$out['portfolio youtube']   = nectar_portfolio_video_popup_link( get_post( 31 ), '1', 'https://youtu.be/abcdefghijk', '' );

	foreach ( array( 10, 12, 13, 15 ) as $id ) {
		$out[ "single {$id}" ] = pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/single-pkwy_stream.php', array( $id ) );
	}
	$out['single playlist']       = pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/single-pkwy_stream_playlist.php', array( 20 ) );
	$out['single empty playlist'] = pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/single-pkwy_stream_playlist.php', array( 21 ) );
	$out['archive']               = pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/archive-pkwy_stream.php', array( 10, 11, 12, 13, 14, 15 ) );
	$out['archive empty']         = pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/archive-pkwy_stream.php', array() );
	$out['playlist archive']      = pkwy_mux_test_page( PKWY_MUX_DIR . 'templates/archive-pkwy_stream_playlist.php', array( 20, 21 ) );
	return $out;
}

if ( realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	error_reporting( E_ALL );
	echo json_encode( pkwy_mux_test_render_all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
}
