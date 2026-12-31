<?php
/**
 * Cleans up plugin options and scheduled cron when the plugin is deleted.
 *
 * NOTE: We deliberately do NOT delete Stream posts, Stream Playlist posts,
 * postmeta, taxonomy terms, or anything in the MUX account. Deletion is the
 * site owner's job — uninstalling the plugin should not destroy content.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'pkwy_mux_settings' );
delete_site_transient( 'pkwy_mux_latest_release' );

$ts = wp_next_scheduled( 'pkwy_mux_asset_sync' );
if ( $ts ) {
	wp_unschedule_event( $ts, 'pkwy_mux_asset_sync' );
}
