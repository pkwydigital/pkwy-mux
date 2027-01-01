<?php
/** Events from another site on the same Mux account change nothing here, and a video another stream uses is never deleted. */
require_once __DIR__ . '/site.php';
foreach ( array( 'mux-client', 'webhook-handler' ) as $c ) { require_once PKWY_MUX_DIR . "includes/class-{$c}.php"; }
require_once PKWY_MUX_DIR . 'admin/class-stream-meta-box.php';

use PKWY_MUX\CPT_Stream;
use PKWY_MUX\Stream_Meta_Box;
use PKWY_MUX\Webhook_Handler;

function wp_cache_delete( $id, $group = '' ) { return true; }
function update_post_meta( $id, $k, $v, $prev = '' ) { $GLOBALS['pkwy_mux_posts'][ $id ]['meta'][ $k ] = $v; return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pkwy_mux_posts'][ $id ]['meta'][ $k ] ); return true; }
class WP_Query {
	public $posts = array();
	public function __construct( $a ) {
		$m = $a['meta_query'][0];
		foreach ( $GLOBALS['pkwy_mux_posts'] as $id => $p ) { if ( $a['post_type'] === $p['type'] && isset( $p['meta'][ $m['key'] ] ) && $m['value'] === $p['meta'][ $m['key'] ] ) { $this->posts[] = $id; } }
	}
}

// --- webhook events --------------------------------------------------------
function streams( $meta ) { // post id => array( upload id, asset id )
	pkwy_mux_test_reset();
	$GLOBALS['pkwy_mux_options'] = array( PKWY_MUX_OPT_KEY => array( 'webhook_secret' => 's' ) );
	foreach ( $meta as $id => $ids ) {
		$GLOBALS['pkwy_mux_posts'][ $id ]['meta'][ PKWY_MUX_META_UPLOAD_ID ] = $ids[0];
		$GLOBALS['pkwy_mux_posts'][ $id ]['meta'][ PKWY_MUX_META_ASSET_ID ]  = $ids[1];
	}
}
function event( $type, $data ) {
	$body = json_encode( array( 'type' => $type, 'data' => $data ) );
	$t    = time();
	$r    = ( new Webhook_Handler() )->receive( new WP_REST_Request( array(), $body, array( 'mux_signature' => "t={$t},v1=" . hash_hmac( 'sha256', "{$t}.{$body}", 's' ) ) ) );
	return isset( $r->data['note'] ) ? $r->data['note'] : 'routed';
}
function asset( $id, $upload, $pass = '10' ) { return array( 'id' => $id, 'upload_id' => $upload, 'passthrough' => $pass, 'status' => 'ready', 'playback_ids' => array( array( 'policy' => 'public', 'id' => "PB-{$id}" ) ) ); }
function playback( $id ) { return get_post_meta( $id, PKWY_MUX_META_PLAYBACK_ID, true ); }

$foreign = array(
	'video.upload.asset_created'             => array( 'id' => 'upStaging', 'asset_id' => 'asStaging', 'new_asset_settings' => array( 'passthrough' => '10' ) ),
	'video.upload.errored'                   => array( 'id' => 'upStaging', 'new_asset_settings' => array( 'passthrough' => '10' ) ),
	'video.asset.created'                    => asset( 'asStaging', 'upStaging' ),
	'video.asset.ready'                      => asset( 'asStaging', 'upStaging' ),
	'video.asset.updated'                    => asset( 'asStaging', 'upStaging' ),
	'video.asset.errored'                    => asset( 'asStaging', 'upStaging' ),
	'video.asset.deleted'                    => asset( 'asStaging', 'upStaging' ),
	'video.asset.static_renditions.deleted'  => asset( 'asStaging', 'upStaging' ),
);
foreach ( $foreign as $type => $data ) {
	foreach ( array( 'a live video' => array( 'upLive', 'asLive' ), 'no video yet' => array( '', '' ) ) as $what => $ids ) {
		streams( array( 10 => $ids ) );
		$before = $GLOBALS['pkwy_mux_posts'];
		$note   = event( $type, $data );
		pkwy_mux_assert( "another site's {$type}, same post number, {$what}: nothing changes", array( $note, $GLOBALS['pkwy_mux_posts'] === $before ), array( 'unrouted', true ) );
	}
}

streams( array( 15 => array( 'up1', '' ) ) );
pkwy_mux_assert( 'own upload: asset created', array( event( 'video.upload.asset_created', array( 'id' => 'up1', 'asset_id' => 'as1', 'new_asset_settings' => array( 'passthrough' => '15' ) ) ), get_post_meta( 15, PKWY_MUX_META_ASSET_ID, true ) ), array( 'routed', 'as1' ) );
pkwy_mux_assert( 'own upload: ready', array( event( 'video.asset.ready', asset( 'as1', 'up1', '15' ) ), playback( 15 ) ), array( 'routed', 'PB-as1' ) );
streams( array( 15 => array( 'up1', '' ) ) );
pkwy_mux_assert( 'own upload: ready, asset-created event missed', array( event( 'video.asset.ready', asset( 'as1', 'up1', '15' ) ), playback( 15 ) ), array( 'routed', 'PB-as1' ) );
streams( array( 15 => array( 'up1', '' ) ) );
pkwy_mux_assert( 'own upload: failed', array( event( 'video.upload.errored', array( 'id' => 'up1', 'new_asset_settings' => array( 'passthrough' => '15' ) ) ), get_post_meta( 15, PKWY_MUX_META_STATUS, true ) ), array( 'routed', 'errored' ) );
streams( array( 15 => array( 'up2', 'as1' ) ) );
pkwy_mux_assert( 'replacing a video: the new one arrives', array( event( 'video.asset.ready', asset( 'as2', 'up2', '15' ) ), playback( 15 ) ), array( 'routed', 'PB-as2' ) );
pkwy_mux_assert( 'replacing a video: deleting the old one at Mux leaves the new one alone', array( event( 'video.asset.deleted', asset( 'as1', 'up1', '15' ) ), get_post_meta( 15, PKWY_MUX_META_STATUS, true ) ), array( 'unrouted', 'ready' ) );
streams( array( 10 => array( 'upLive', 'asLive' ), 15 => array( 'up1', 'as1' ) ) );
pkwy_mux_assert( 'post number from another site, video of ours: found by the video', array( event( 'video.asset.ready', asset( 'as1', 'up1', '10' ) ), playback( 15 ), playback( 10 ) ), array( 'routed', 'PB-as1', 'pbPlainsimple' ) );
streams( array( 10 => array( 'up1', 'as1' ), 12 => array( 'up1', 'as1' ) ) );
event( 'video.asset.ready', asset( 'as1', 'up1', '12' ) );
pkwy_mux_assert( 'two streams, one video: the one it was uploaded to', array( playback( 10 ), playback( 12 ) ), array( 'pbPlainsimple', 'PB-as1' ) );
streams( array( 15 => array( 'up1', 'as1' ) ) );
pkwy_mux_assert( 'captions events name the video in asset_id', event( 'video.asset.track.ready', array( 'id' => 'track1', 'type' => 'text', 'asset_id' => 'as1' ) ), 'routed' );
pkwy_mux_assert( 'captions on another site\'s video', event( 'video.asset.track.ready', array( 'id' => 'track1', 'type' => 'text', 'asset_id' => 'asStaging' ) ), 'unrouted' );

// --- deleting --------------------------------------------------------------
$GLOBALS['sent'] = array();
function wp_remote_request( $url, $args ) { $GLOBALS['sent'][] = $args['method'] . ' ' . basename( $url ); return array(); }
function wp_remote_retrieve_response_code( $r ) { return 204; }
function wp_remote_retrieve_body( $r ) { return ''; }
function check_admin_referer( $a ) { return true; }
function wp_get_referer() { return 'x'; }
function wp_safe_redirect( $u ) { throw new Exception( 'redirect' ); }
class Fake_DB { // stands in for the query; build/localwp runs the real one
	public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta'; public $last_error = ''; private $args;
	public function prepare( $q, ...$args ) { $this->args = $args; return $q; }
	public function get_col( $q ) {
		if ( '' !== $this->last_error ) { return array(); }
		$out = array();
		foreach ( $GLOBALS['pkwy_mux_posts'] as $id => $p ) { if ( $id !== end( $this->args ) && isset( $p['meta'][ PKWY_MUX_META_ASSET_ID ] ) && in_array( $p['meta'][ PKWY_MUX_META_ASSET_ID ], $this->args, true ) ) { $out[] = (string) $id; } }
		return $out;
	}
}
function deleting( $meta, $db_error = '' ) {
	streams( $meta );
	$GLOBALS['sent'] = array();
	$GLOBALS['gone'] = array();
	$GLOBALS['pkwy_mux_transients'] = array();
	$GLOBALS['pkwy_mux_options'][ PKWY_MUX_OPT_KEY ] += array( 'mux_token_id' => 'id', 'mux_token_secret' => base64_encode( 'secret' ) );
	$GLOBALS['pkwy_mux_user'] = array( 'caps' => array( 'upload_files' ), 'own' => array( 10, 12 ) );
	$GLOBALS['wpdb'] = new Fake_DB();
	$GLOBALS['wpdb']->last_error = $db_error;
	add_action( 'pkwy_mux_stream_deleted', function ( $id ) { $GLOBALS['gone'][] = $id; } );
}
function purge( $id ) { ( new CPT_Stream() )->handle_before_delete_post( $id, get_post( $id ) ); unset( $GLOBALS['pkwy_mux_posts'][ $id ] ); }
function press_delete( $id ) { $_GET['post'] = $id; try { ( new Stream_Meta_Box() )->handle_delete_asset(); } catch ( Exception $e ) {} }
function notice() { $n = get_transient( 'pkwy_mux_admin_notice_0' ); return is_array( $n ) ? $n : array( 'type' => '', 'message' => '' ); }

deleting( array( 10 => array( 'up1', 'as1' ), 12 => array( 'up2', 'as2' ) ) );
purge( 10 );
pkwy_mux_assert( 'its own video is deleted with it', array( $GLOBALS['sent'], $GLOBALS['gone'] ), array( array( 'DELETE as1' ), array( 10 ) ) );

deleting( array( 10 => array( 'up1', 'as1' ), 12 => array( 'up1', 'as1' ) ) );
purge( 10 );
pkwy_mux_assert( 'a shared video is kept, and not announced as deleted', array( $GLOBALS['sent'], $GLOBALS['gone'] ), array( array(), array() ) );
pkwy_mux_assert( 'the editor is told why', strpos( notice()['message'], 'Featured image' ) !== false, true );
purge( 12 );
pkwy_mux_assert( 'the last stream takes the video with it', array( $GLOBALS['sent'], $GLOBALS['gone'] ), array( array( 'DELETE as1' ), array( 12 ) ) );

deleting( array( 10 => array( 'up1', 'as1' ) ), 'the database said no' );
purge( 10 );
pkwy_mux_assert( 'when the check itself fails, the video is kept', array( $GLOBALS['sent'], notice()['type'] ), array( array(), 'error' ) );

deleting( array( 10 => array( 'up1', 'as1' ), 12 => array( 'up1', 'as1' ) ) );
press_delete( 10 );
pkwy_mux_assert( 'delete button, shared: refused, nothing cleared', array( $GLOBALS['sent'], $GLOBALS['gone'], get_post_meta( 10, PKWY_MUX_META_ASSET_ID, true ), notice()['type'] ), array( array(), array(), 'as1', 'error' ) );
pkwy_mux_assert( 'delete button, shared: names the other stream', strpos( notice()['message'], 'Featured image' ) !== false, true );
deleting( array( 10 => array( 'up1', 'as1' ) ) );
press_delete( 10 );
pkwy_mux_assert( 'delete button, not shared: works as before', array( $GLOBALS['sent'], $GLOBALS['gone'], get_post_meta( 10, PKWY_MUX_META_ASSET_ID, true ) ), array( array( 'DELETE as1' ), array( 10 ), '' ) );

pkwy_mux_results();
