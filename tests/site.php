<?php
/**
 * A pretend site: a few streams and playlists, plus the WordPress functions the
 * front-end code calls. Set PKWY_MUX_TEST_DIR to load another copy of the plugin.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/hooks.php';

$dir = getenv( 'PKWY_MUX_TEST_DIR' );
define( 'PKWY_MUX_DIR', $dir ? rtrim( $dir, '/' ) . '/' : dirname( __DIR__ ) . '/' );
define( 'PKWY_MUX_URL', 'https://example.test/wp-content/plugins/pkwy-mux/' );
define( 'PKWY_MUX_VERSION', '9.9.9' );
define( 'PKWY_MUX_REST_NS', 'pkwy-mux/v1' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'OBJECT', 'OBJECT' );
// The real constants, minus the ones bootstrap.php already set.
preg_match_all( "/^define\( '(PKWY_MUX_(?:CPT|TAX|META|CRON)_\w+)', +'([^']+)' \);/m", file_get_contents( PKWY_MUX_DIR . 'pkwy-mux.php' ), $m, PREG_SET_ORDER );
foreach ( $m as $c ) { if ( ! defined( $c[1] ) ) { define( $c[1], $c[2] ); } }

function pkwy_mux_test_stream( $title, $type, $meta = array(), $extra = array() ) {
	return array_merge( array( 'type' => PKWY_MUX_CPT_STREAM, 'title' => $title, 'meta' => array_merge( array(
		PKWY_MUX_META_PLAYBACK_ID => 'pb' . preg_replace( '/\W/', '', $title ), PKWY_MUX_META_MEDIA_TYPE => $type, PKWY_MUX_META_STATUS => 'ready', PKWY_MUX_META_DURATION => 213.4,
	), $meta ) ), $extra );
}
function pkwy_mux_test_reset() {
	$GLOBALS['pkwy_mux_hooks'] = array();
	$GLOBALS['pkwy_mux_posts'] = array(
		10 => pkwy_mux_test_stream( 'Plain & simple', 'video' ),
		11 => pkwy_mux_test_stream( 'Custom poster', 'video', array( 'pkwy_stream_poster' => '901', PKWY_MUX_META_THUMB_TIME => '4.50', PKWY_MUX_META_THUMB_FIT => 'crop' ) ),
		12 => pkwy_mux_test_stream( 'Featured image', 'video', array( PKWY_MUX_META_THUMB_ANIMATED => '1' ), array( 'featured' => 902, 'excerpt' => 'Short & sweet', 'content' => '<p>Body</p>' ) ),
		13 => pkwy_mux_test_stream( 'Sound', 'audio', array( 'pkwy_stream_transcript' => '<p>Words.</p>', PKWY_MUX_META_ALLOW_DOWNLOAD => '1', PKWY_MUX_META_STATIC_RENDS => 'ready' ) ),
		14 => pkwy_mux_test_stream( 'Download', 'video', array( PKWY_MUX_META_ALLOW_DOWNLOAD => '1', PKWY_MUX_META_STATIC_RENDS => 'ready', PKWY_MUX_META_THUMB_TIME => '7', PKWY_MUX_META_THUMB_ANIMATED => '1' ) ),
		15 => pkwy_mux_test_stream( 'Waiting', 'video', array( PKWY_MUX_META_PLAYBACK_ID => '', PKWY_MUX_META_STATUS => 'waiting' ) ),
		20 => array( 'type' => PKWY_MUX_CPT_STREAM_PLAYLIST, 'title' => 'Mixed list', 'content' => '', 'meta' => array( 'pkwy_playlist_items' => array(
			array( 'stream' => 10, 'display_override' => 'inherit', 'autoplay' => false, 'muted' => false, 'loop' => false ),
			array( 'stream' => 13, 'display_override' => 'audio', 'autoplay' => false, 'muted' => false, 'loop' => true ),
			array( 'stream' => 0 ),
			array( 'stream' => 14 ),
		) ) ),
		21 => array( 'type' => PKWY_MUX_CPT_STREAM_PLAYLIST, 'title' => 'Empty list', 'meta' => array() ),
		30 => array( 'type' => 'page', 'title' => 'A page', 'content' => '[nectar_slider id="40"]', 'meta' => array( 'pkwy_page_background_stream' => 11 ) ),
		31 => array( 'type' => 'page', 'title' => 'Page without', 'content' => '', 'meta' => array() ),
		40 => array( 'type' => 'nectar_slider', 'title' => 'Slide', 'meta' => array( '_nectar_media_pkwy_mux_stream' => 12 ) ),
		50 => array( 'type' => 'portfolio', 'title' => 'Work', 'meta' => array( '_pkwy_mux_portfolio_stream' => 10 ) ),
	);
	$GLOBALS['pkwy_mux_current'] = 0;
	$GLOBALS['pkwy_mux_loop']    = array();
	$GLOBALS['pkwy_mux_view']    = '';
}

function pkwy_mux_test_post( $id ) { return isset( $GLOBALS['pkwy_mux_posts'][ $id ] ) ? $GLOBALS['pkwy_mux_posts'][ $id ] : null; }
function pkwy_mux_test_field( $id, $k ) { $p = pkwy_mux_test_post( $id ); return isset( $p[ $k ] ) ? $p[ $k ] : ''; }
function get_post( $id = 0 ) {
	if ( is_object( $id ) ) { return $id; }
	$id = $id ? $id : $GLOBALS['pkwy_mux_current'];
	$p  = pkwy_mux_test_post( $id );
	return $p ? (object) array( 'ID' => $id, 'post_type' => $p['type'], 'post_title' => $p['title'], 'post_content' => pkwy_mux_test_field( $id, 'content' ) ) : null;
}
function get_page_by_path( $slug, $o = '', $type = '' ) {
	foreach ( $GLOBALS['pkwy_mux_posts'] as $id => $p ) { if ( $type === $p['type'] && $slug === strtolower( str_replace( ' ', '-', $p['title'] ) ) ) { return get_post( $id ); } }
	return null;
}
function get_field( $k, $id ) { return get_post_meta( $id, $k, true ); }
function get_current_user_id() { return 0; }
function get_the_terms( $id, $tax ) { return 10 === (int) $id ? array( (object) array( 'slug' => 'news', 'name' => 'News' ) ) : false; }
function get_term_link( $t ) { return 'https://example.test/stream-category/' . $t->slug . '/'; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_get_attachment_image_url( $id, $size = '' ) { return $id > 900 ? "https://example.test/img-{$id}.jpg?a=1&b=2" : false; }
function has_post_thumbnail( $id = 0 ) { return (bool) pkwy_mux_test_field( $id ? $id : $GLOBALS['pkwy_mux_current'], 'featured' ); }
function get_the_post_thumbnail_url( $id = 0, $size = '' ) { return wp_get_attachment_image_url( (int) pkwy_mux_test_field( $id, 'featured' ) ); }
function esc_url( $u ) { return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), str_replace( array( '"', '<', '>', ' ' ), '', (string) $u ) ); }
function esc_url_raw( $u ) { return (string) $u; }
function esc_attr__( $t, $d = '' ) { return esc_attr( $t ); }
function esc_html_e( $t, $d = '' ) { echo esc_html( $t ); }
function _n( $one, $many, $n, $d = '' ) { return 1 === $n ? $one : $many; }
function shortcode_atts( $pairs, $atts, $tag = '' ) { return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) ); }
function do_shortcode( $s ) { return $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_generate_uuid4() { return 'uuid'; }
$GLOBALS['pkwy_mux_assets'] = array();
function wp_script_is( $h, $s = '' ) { return true; }
function wp_style_is( $h, $s = '' ) { return true; }
function wp_enqueue_script( $h ) { $GLOBALS['pkwy_mux_assets'][ $h ] = 1; }
function wp_enqueue_style( $h ) { $GLOBALS['pkwy_mux_assets'][ $h ] = 1; }
// Views and the loop.
function is_singular( $type = '' ) { return 'single' === $GLOBALS['pkwy_mux_view'] && ( '' === $type || get_post_type( $GLOBALS['pkwy_mux_current'] ) === $type ); }
function is_post_type_archive( $type = '' ) { return $GLOBALS['pkwy_mux_view'] === 'archive:' . $type; }
function locate_template( $names ) { return ''; }
function get_queried_object_id() { return $GLOBALS['pkwy_mux_current']; }
function have_posts() { return (bool) $GLOBALS['pkwy_mux_loop']; }
function the_post() { $GLOBALS['pkwy_mux_current'] = array_shift( $GLOBALS['pkwy_mux_loop'] ); }
function get_the_ID() { return $GLOBALS['pkwy_mux_current']; }
function get_header() { echo '[header]'; }
function get_footer() { echo '[footer]'; }
function get_post_type_archive_link( $t ) { return "https://example.test/{$t}/"; }
function get_permalink( $id = 0 ) { return 'https://example.test/?p=' . ( $id ? $id : $GLOBALS['pkwy_mux_current'] ); }
function the_permalink() { echo esc_url( get_permalink() ); }
function the_title() { echo esc_html( get_the_title( $GLOBALS['pkwy_mux_current'] ) ); }
function get_the_content() { return pkwy_mux_test_field( $GLOBALS['pkwy_mux_current'], 'content' ); }
function the_content() { echo get_the_content(); }
function get_the_excerpt() { return pkwy_mux_test_field( $GLOBALS['pkwy_mux_current'], 'excerpt' ); }
function has_excerpt() { return '' !== get_the_excerpt(); }
function the_excerpt() { echo esc_html( get_the_excerpt() ); }
function post_type_archive_title( $p = '', $show = true ) { return 'Archive'; }
function get_the_post_type_description() { return ''; }
function the_posts_pagination( $a = array() ) { echo '[pages]'; }

foreach ( array( 'extend', 'plugin', 'capabilities', 'salient-theme', 'render', 'shortcode', 'vc-salient-extensions', 'background-video', 'templates', 'transcript', 'cpt-stream', 'cpt-stream-playlist' ) as $c ) {
	if ( is_file( PKWY_MUX_DIR . "includes/class-{$c}.php" ) ) { require_once PKWY_MUX_DIR . "includes/class-{$c}.php"; }
}
require_once PKWY_MUX_DIR . 'includes/randomizer/class-vc-extensions.php';
require_once PKWY_MUX_DIR . 'includes/portfolio-popup-fn.php';
pkwy_mux_test_reset();

/** Include a template the way WordPress does and return the page, whitespace collapsed. */
function pkwy_mux_test_page( $file, $ids, $view = 'single' ) {
	$GLOBALS['pkwy_mux_loop'] = $ids;
	$GLOBALS['pkwy_mux_view'] = $view;
	ob_start();
	include $file;
	return trim( preg_replace( array( '/\s+/', '/> </' ), array( ' ', '><' ), ob_get_clean() ) );
}
function pkwy_mux_test_footer( $page ) {
	$GLOBALS['pkwy_mux_current'] = $page;
	$GLOBALS['pkwy_mux_view']    = 'single';
	ob_start();
	( new \PKWY_MUX\Background_Video() )->collect_and_emit();
	return trim( ob_get_clean() );
}
