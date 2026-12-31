<?php
/** Mux events reach other code once per change, and upload, caption and sync settings can be filtered. */
require_once __DIR__ . '/site.php';
foreach ( array( 'mux-client', 'direct-upload', 'webhook-handler', 'asset-sync' ) as $c ) { require_once PKWY_MUX_DIR . "includes/class-{$c}.php"; }

use PKWY_MUX\Asset_Sync;
use PKWY_MUX\Direct_Upload;
use PKWY_MUX\Webhook_Handler;

$GLOBALS['race'] = null; // runs once, between reading a value and writing it
function wp_cache_delete( $id, $group = '' ) { return true; }
function update_post_meta( $id, $k, $v, $prev = '' ) {
	if ( '' !== $prev && $GLOBALS['race'] ) { $r = $GLOBALS['race']; $GLOBALS['race'] = null; $r(); }
	$old = get_post_meta( $id, $k, true );
	if ( '' !== $prev ? $old !== $prev : $old === $v ) { return false; }
	$GLOBALS['pkwy_mux_posts'][ $id ]['meta'][ $k ] = $v;
	return true;
}
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pkwy_mux_posts'][ $id ]['meta'][ $k ] ); return true; }
class WP_Query { public $posts = array(); public function __construct( $a ) { $GLOBALS['query'] = $a; } }

$GLOBALS['fired'] = array();
function start( $status = 'waiting', $asset = 'as1' ) {
	pkwy_mux_test_reset();
	$GLOBALS['fired'] = array();
	$GLOBALS['pkwy_mux_options'] = array( PKWY_MUX_OPT_KEY => array( 'webhook_secret' => 's' ) );
	$GLOBALS['pkwy_mux_posts'][15]['meta'][ PKWY_MUX_META_STATUS ]   = $status;
	$GLOBALS['pkwy_mux_posts'][15]['meta'][ PKWY_MUX_META_ASSET_ID ] = $asset;
	foreach ( array( 'ready', 'errored', 'deleted' ) as $e ) {
		add_action( "pkwy_mux_stream_{$e}", function ( $id, $what ) use ( $e ) { $GLOBALS['fired'][] = array( $e, $id, is_array( $what ) ? get_post_meta( $id, PKWY_MUX_META_PLAYBACK_ID, true ) : $what ); }, 10, 2 );
	}
}
function get_posts( $a ) { return array(); }
function hook_in( $type, $data ) {
	$data['passthrough'] = '15';
	$body = json_encode( array( 'type' => $type, 'data' => $data ) );
	$t    = time();
	return ( new Webhook_Handler() )->receive( new WP_REST_Request( array(), $body, array( 'mux_signature' => "t={$t},v1=" . hash_hmac( 'sha256', "{$t}.{$body}", 's' ) ) ) );
}
$asset  = array( 'id' => 'as1', 'status' => 'ready', 'playback_ids' => array( array( 'policy' => 'public', 'id' => 'NEW' ) ) );
$status = function () { return get_post_meta( 15, PKWY_MUX_META_STATUS, true ); };

start();
hook_in( 'video.asset.ready', $asset );
hook_in( 'video.asset.ready', $asset );
hook_in( 'video.asset.updated', $asset );
pkwy_mux_assert( 'ready: once, after the details are saved', $GLOBALS['fired'], array( array( 'ready', 15, 'NEW' ) ) );
pkwy_mux_assert( 'ready: status', $status(), 'ready' );

start( 'ready' );
hook_in( 'video.asset.updated', $asset );
pkwy_mux_assert( 'a stream that was already ready stays quiet', $GLOBALS['fired'], array() );

start( 'preparing' );
hook_in( 'video.asset.updated', array_merge( $asset, array( 'status' => 'preparing' ) ) );
pkwy_mux_assert( 'an update while Mux is still working is not "ready"', array( $status(), $GLOBALS['fired'] ), array( 'preparing', array() ) );
hook_in( 'video.asset.ready', $asset );
pkwy_mux_assert( 'and the real one is', array( $status(), count( $GLOBALS['fired'] ) ), array( 'ready', 1 ) );

start();
$GLOBALS['race'] = function () use ( $asset ) { Webhook_Handler::apply_asset_ready( 15, $asset ); };
Webhook_Handler::apply_asset_ready( 15, $asset );
pkwy_mux_assert( 'webhook and sync at the same moment: once', count( $GLOBALS['fired'] ), 1 );
start();
$GLOBALS['race'] = function () { $GLOBALS['pkwy_mux_posts'][15]['meta'][ PKWY_MUX_META_STATUS ] = 'preparing'; };
Webhook_Handler::apply_asset_ready( 15, $asset );
pkwy_mux_assert( 'status moved under us: still ready, still announced', array( $status(), count( $GLOBALS['fired'] ) ), array( 'ready', 1 ) );

start();
$bad = array( 'id' => 'as1', 'errors' => array( array( 'messages' => array( 'Bad <b>file' ) ) ) );
hook_in( 'video.asset.errored', $bad );
hook_in( 'video.asset.errored', $bad );
pkwy_mux_assert( 'errored: once, with the message', $GLOBALS['fired'], array( array( 'errored', 15, 'Bad file' ) ) );
start();
hook_in( 'video.asset.deleted', array( 'id' => 'as1' ) );
hook_in( 'video.asset.deleted', array( 'id' => 'as1' ) );
pkwy_mux_assert( 'deleted at Mux: once, as deleted', $GLOBALS['fired'], array( array( 'deleted', 15, 'as1' ) ) );
start( '', '' );
hook_in( 'video.asset.deleted', array( 'id' => 'as1' ) );
pkwy_mux_assert( 'deleted from WordPress first: no second announcement', $GLOBALS['fired'], array() );

class Fake_Client {
	public $asset; public $upload = array();
	public function __construct( $a ) { $this->asset = $a; }
	public function is_configured() { return true; }
	public function get_asset( $id ) { return $this->asset; }
	public function get_upload( $id ) { return $this->upload; }
}
start();
Asset_Sync::sync_one( 15, new Fake_Client( $asset ) ); Asset_Sync::sync_one( 15, new Fake_Client( $asset ) );
pkwy_mux_assert( 'sync: ready once', $GLOBALS['fired'], array( array( 'ready', 15, 'NEW' ) ) );
start();
Asset_Sync::sync_one( 15, new Fake_Client( array( 'status' => 'errored' ) ) );
pkwy_mux_assert( 'sync: errored', $GLOBALS['fired'], array( array( 'errored', 15, 'asset error' ) ) );

// --- settings --------------------------------------------------------------
start();
$GLOBALS['pkwy_mux_options'][ PKWY_MUX_OPT_KEY ] = array( 'default_video_quality' => 'basic', 'default_post_status' => 'draft' );
pkwy_mux_assert( 'upload settings: as saved', Direct_Upload::upload_settings( 15 ), array( 'video_quality' => 'basic', 'post_status' => 'draft' ) );
add_filter( 'pkwy_mux_upload_settings', function ( $s, $id ) { return array( 'video_quality' => 15 === $id ? 'plus' : 'x', 'post_status' => 'private' ); }, 10, 2 );
pkwy_mux_assert( 'upload settings: filtered, junk ignored', Direct_Upload::upload_settings( 15 ), array( 'video_quality' => 'plus', 'post_status' => 'draft' ) );
pkwy_mux_assert( 'upload settings: junk quality ignored', Direct_Upload::upload_settings( 10 )['video_quality'], 'basic' );
pkwy_mux_assert( 'captions: English', array( Direct_Upload::caption_language( 15 ), Direct_Upload::caption_name( 'en' ) ), array( 'en', 'English (auto-generated)' ) );
add_filter( 'pkwy_mux_caption_language', function () { return 'es'; } );
pkwy_mux_assert( 'captions: filtered', Direct_Upload::caption_language( 15 ), 'es' );
pkwy_mux_assert( 'captions: not named English', strpos( Direct_Upload::caption_name( 'es' ), 'English' ), false );
add_filter( 'pkwy_mux_caption_language', function () { return array(); }, 20 );
pkwy_mux_assert( 'captions: junk ignored', Direct_Upload::caption_language( 15 ), 'en' );

start();
$GLOBALS['pkwy_mux_options'][ PKWY_MUX_OPT_KEY ] = array();
$find = new ReflectionMethod( Asset_Sync::class, 'find_pending_streams' );
$find->setAccessible( true );
$find->invoke( null );
pkwy_mux_assert( 'sync query: 50 at a time', $GLOBALS['query']['posts_per_page'], 50 );
add_filter( 'pkwy_mux_sync_query_args', function ( $a ) { $a['posts_per_page'] = 5; $a['post_type'] = 'page'; unset( $a['fields'] ); return $a; } );
$find->invoke( null );
pkwy_mux_assert( 'sync query: filtered, still streams, still ids', array( $GLOBALS['query']['posts_per_page'], $GLOBALS['query']['post_type'], $GLOBALS['query']['fields'] ), array( 5, 'pkwy_stream', 'ids' ) );

pkwy_mux_results();
