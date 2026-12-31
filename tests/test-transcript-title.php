<?php
/**
 * The visible transcript heading is a site setting, shown unless turned off.
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../includes/class-extend.php';
require_once __DIR__ . '/../includes/class-plugin.php';
require_once __DIR__ . '/../includes/class-transcript.php';
require_once __DIR__ . '/../admin/class-admin.php';

use PKWY_MUX\Admin;
use PKWY_MUX\Plugin;
use PKWY_MUX\Transcript;

$GLOBALS['pkwy_mux_meta'][ Transcript::META_KEY ] = '<p>Hello there.</p>';

function pkwy_mux_test_render( $option ) {
	$GLOBALS['pkwy_mux_options'] = null === $option ? array() : array( PKWY_MUX_OPT_KEY => $option );
	return Transcript::render( 7 );
}

$h3 = '<h3 class="pkwy-mux-transcript-title">Transcript: Welcome</h3>';

pkwy_mux_assert( 'never saved: heading shown', substr_count( pkwy_mux_test_render( null ), $h3 ), 1 );
pkwy_mux_assert( 'saved before the setting existed: heading shown', substr_count( pkwy_mux_test_render( array( 'mux_token_id' => 'x' ) ), $h3 ), 1 );
pkwy_mux_assert( 'on: heading shown', substr_count( pkwy_mux_test_render( array( 'show_transcript_title' => '1' ) ), $h3 ), 1 );

$hidden = pkwy_mux_test_render( array( 'show_transcript_title' => '0' ) );
pkwy_mux_assert( 'off: no heading', substr_count( $hidden, '<h3' ), 0 );
pkwy_mux_assert( 'off: region keeps its accessible name', substr_count( $hidden, 'role="region" aria-label="Transcript: Welcome"' ), 1 );
pkwy_mux_assert( 'off: transcript body still there', substr_count( $hidden, '<p>Hello there.</p>' ), 1 );
pkwy_mux_assert( 'integer 0, as wp-cli may store it: no heading', substr_count( pkwy_mux_test_render( array( 'show_transcript_title' => 0 ) ), '<h3' ), 0 );

// Saving.
$admin = new Admin();
$GLOBALS['pkwy_mux_options'] = array( PKWY_MUX_OPT_KEY => array( 'mux_token_id' => 'keep', 'show_transcript_title' => '0' ) );
$saved = $admin->sanitize( array( 'default_post_status' => 'draft' ) );
pkwy_mux_assert( 'a save without the field keeps the choice', $saved['show_transcript_title'], '0' );
pkwy_mux_assert( 'a save without the field keeps other settings', $saved['mux_token_id'], 'keep' );
$saved = $admin->sanitize( array( 'show_transcript_title' => '1' ) );
pkwy_mux_assert( 'ticked saves 1', $saved['show_transcript_title'], '1' );
$saved = $admin->sanitize( array( 'show_transcript_title' => '0' ) );
pkwy_mux_assert( 'unticked saves 0', $saved['show_transcript_title'], '0' );
$saved = $admin->sanitize( array( 'show_transcript_title' => '<b>x' ) );
pkwy_mux_assert( 'junk falls back to shown', $saved['show_transcript_title'], '1' );

pkwy_mux_results();
