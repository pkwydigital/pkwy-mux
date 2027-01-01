<?php
/**
 * Who may touch a stream, what the public webhook URL gives away, and what a
 * signed-out REST list shows.
 */

require_once __DIR__ . '/bootstrap.php';
define( 'PKWY_MUX_META_ASSET_ID', '_pkwy_mux_asset_id' );
define( 'PKWY_MUX_META_UPLOAD_ID', '_pkwy_mux_upload_id' );
define( 'PKWY_MUX_REST_NS', 'pkwy-mux/v1' );
define( 'PKWY_MUX_VERSION', '9.9.9' );
foreach ( array( 'plugin', 'capabilities', 'direct-upload', 'webhook-handler', 'mux-client', 'cpt-stream' ) as $c ) {
	require_once __DIR__ . '/../includes/class-' . $c . '.php';
}

use PKWY_MUX\Capabilities;
use PKWY_MUX\CPT_Stream;
use PKWY_MUX\Direct_Upload;
use PKWY_MUX\Webhook_Handler;

// --- upload routes: the user must be able to edit that stream --------------
$up  = new Direct_Upload();
$can = function ( $params ) use ( $up ) { return true === $up->permission_upload( new WP_REST_Request( $params ) ); };

$GLOBALS['pkwy_mux_user'] = array( 'caps' => array( 'upload_files', 'edit_posts' ), 'own' => array( 10 ) );
pkwy_mux_assert( 'author, own stream (route id)', $can( array( 'id' => '10' ) ), true );
pkwy_mux_assert( 'author, own stream (post_id)', $can( array( 'post_id' => 10 ) ), true );
pkwy_mux_assert( 'author, new stream', $can( array( 'filename' => 'a.mp4' ) ), true );
pkwy_mux_assert( 'author, someone else\'s stream (route id)', $can( array( 'id' => '11' ) ), false );
pkwy_mux_assert( 'author, someone else\'s stream (post_id)', $can( array( 'post_id' => 11 ) ), false );
pkwy_mux_assert( 'own route id cannot smuggle another post_id', $can( array( 'id' => '10', 'post_id' => 11 ) ), false );
$GLOBALS['pkwy_mux_user'] = array( 'caps' => array( 'edit_posts' ), 'own' => array( 10 ) );
pkwy_mux_assert( 'no upload_files, own stream', $can( array( 'id' => '10' ) ), false );
pkwy_mux_assert( 'can_edit_stream needs both', Capabilities::can_edit_stream( 10 ), false );
$GLOBALS['pkwy_mux_user'] = array( 'caps' => array(), 'own' => array() );
pkwy_mux_assert( 'signed out', $can( array( 'filename' => 'a.mp4' ) ), false );

// --- the webhook URL in a browser ------------------------------------------
$hook = new Webhook_Handler();
$info = $hook->describe()->data;
pkwy_mux_assert( 'says it is there', $info['ok'], true );
pkwy_mux_assert( 'does not give away version, secret state or activity',
	array_intersect( array( 'version', 'webhook_secret_present', 'recent_event_count' ), array_keys( $info ) ), array() );

// --- junk posted to the webhook --------------------------------------------
$real = array( 'ts' => 1, 'type' => 'video.asset.ready', 'post_id' => 10, 'note' => 'routed' );
$GLOBALS['pkwy_mux_options'] = array( Webhook_Handler::LOG_OPTION => array_fill( 0, 24, $real ), PKWY_MUX_OPT_KEY => array( 'webhook_secret' => 's' ) );
$GLOBALS['pkwy_mux_writes']  = 0;
$junk = new WP_REST_Request( array(), '{}', array( 'mux_signature' => 't=1,v1=bad' ) );
for ( $i = 0; $i < 50; $i++ ) { $last = $hook->receive( $junk ); }
pkwy_mux_assert( 'junk is refused', $last->data['status'], 401 );
pkwy_mux_assert( '50 junk posts, one database write', $GLOBALS['pkwy_mux_writes'], 1 );
$GLOBALS['pkwy_mux_transients'] = array(); // the pause has passed
$hook->receive( $junk );
$notes = array_count_values( array_column( Webhook_Handler::get_log(), 'note' ) );
pkwy_mux_assert( 'refusals share one row and push nothing out', $notes, array( 'bad_signature' => 1, 'routed' => 24 ) );

$body = '{"type":"video.unknown","data":{}}';
$t    = time();
$good = new WP_REST_Request( array(), $body, array( 'mux_signature' => "t={$t},v1=" . hash_hmac( 'sha256', "{$t}.{$body}", 's' ) ) );
pkwy_mux_assert( 'a properly signed event still gets in', $hook->receive( $good )->status, 200 );

// --- hidden streams in REST lists ------------------------------------------
$cpt = new CPT_Stream();
$GLOBALS['pkwy_mux_user'] = array( 'caps' => array(), 'own' => array() );
$q = $cpt->rest_exclude_hidden( array( 'post_type' => 'pkwy_stream' ) );
pkwy_mux_assert( 'signed out: hidden streams filtered', isset( $q['meta_query'][0][1]['key'] ) ? $q['meta_query'][0][1]['key'] : '', 'pkwy_stream_hidden' );
$q = $cpt->rest_exclude_hidden( array( 'meta_query' => array( array( 'key' => 'x' ) ) ) );
pkwy_mux_assert( 'signed out: an existing meta query is kept', array( count( $q['meta_query'] ), $q['meta_query'][0]['key'] ), array( 2, 'x' ) );
$GLOBALS['pkwy_mux_user'] = array( 'caps' => array( 'edit_posts' ), 'own' => array() );
pkwy_mux_assert( 'editors still see everything', $cpt->rest_exclude_hidden( array( 'post_type' => 'pkwy_stream' ) ), array( 'post_type' => 'pkwy_stream' ) );

pkwy_mux_results();
