<?php
/**
 * Plugin Name:       PKWY MUX
 * Plugin URI:        https://www.pkwydigital.com
 * Description:       Salient-native MUX video and audio integration. Provides a Stream CPT, direct uploads to MUX from the dashboard, native &lt;mux-player&gt; rendering, and tight WPBakery / Salient hooks (rows, full-width sections, video lightbox, page header, nectar slider).
 * Version:           0.14.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Parkway Digital
 * Author URI:        https://www.pkwydigital.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pkwy-mux
 * Domain Path:       /languages
 * Update URI:        https://github.com/pkwydigital/pkwy-mux
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// -----------------------------------------------------------------------------
// Constants.
// -----------------------------------------------------------------------------

define( 'PKWY_MUX_VERSION',    '0.14.0' );
define( 'PKWY_MUX_FILE',       __FILE__ );
define( 'PKWY_MUX_DIR',        plugin_dir_path( __FILE__ ) );
define( 'PKWY_MUX_URL',        plugin_dir_url( __FILE__ ) );
define( 'PKWY_MUX_BASENAME',   plugin_basename( __FILE__ ) );
define( 'PKWY_MUX_REST_NS',    'pkwy-mux/v1' );

// Self-update. Loaded ahead of the dependency checks on purpose.
define( 'PKWY_MUX_SLUG',             'pkwy-mux' );
define( 'PKWY_MUX_UPDATE_REPO',      'pkwydigital/pkwy-mux' );
define( 'PKWY_MUX_UPDATE_TRANSIENT', 'pkwy_mux_latest_release' );
require_once PKWY_MUX_DIR . 'includes/updater.php';

// CPTs.
define( 'PKWY_MUX_CPT_STREAM',           'pkwy_stream' );
define( 'PKWY_MUX_CPT_STREAM_PLAYLIST',  'pkwy_stream_playlist' );
define( 'PKWY_MUX_TAX_CATEGORY',         'pkwy_stream_category' );
define( 'PKWY_MUX_TAX_TAG',              'pkwy_stream_tag' );

// Postmeta keys.
define( 'PKWY_MUX_META_UPLOAD_ID',      '_pkwy_mux_upload_id' );
define( 'PKWY_MUX_META_ASSET_ID',       '_pkwy_mux_asset_id' );
define( 'PKWY_MUX_META_PLAYBACK_ID',    '_pkwy_mux_playback_id' );
define( 'PKWY_MUX_META_STATUS',         '_pkwy_mux_status' );
define( 'PKWY_MUX_META_DURATION',       '_pkwy_mux_duration' );
define( 'PKWY_MUX_META_ASPECT_RATIO',   '_pkwy_mux_aspect_ratio' );
define( 'PKWY_MUX_META_MAX_RESOLUTION', '_pkwy_mux_max_resolution' );
define( 'PKWY_MUX_META_MEDIA_TYPE',     '_pkwy_mux_media_type' );
define( 'PKWY_MUX_META_FILENAME',       '_pkwy_mux_filename' );
define( 'PKWY_MUX_META_ERROR',          '_pkwy_mux_error' );
define( 'PKWY_MUX_META_VIDEO_QUALITY',  '_pkwy_mux_video_quality' );
define( 'PKWY_MUX_META_CREATED_AT',     '_pkwy_mux_created_at' );
define( 'PKWY_MUX_META_TRACKS',         '_pkwy_mux_tracks' );
define( 'PKWY_MUX_META_MP4_SUPPORT',    '_pkwy_mux_mp4_support' );
define( 'PKWY_MUX_META_STATIC_RENDS',   '_pkwy_mux_static_renditions_status' );
define( 'PKWY_MUX_META_ALLOW_DOWNLOAD', '_pkwy_mux_allow_download' );
define( 'PKWY_MUX_META_THUMB_TIME',     '_pkwy_mux_thumbnail_time' );
define( 'PKWY_MUX_META_THUMB_FIT',      '_pkwy_mux_thumbnail_fit' );
define( 'PKWY_MUX_META_THUMB_ANIMATED', '_pkwy_mux_thumbnail_animated' );

// Option keys.
define( 'PKWY_MUX_OPT_KEY',  'pkwy_mux_settings' );
define( 'PKWY_MUX_CRON_SYNC', 'pkwy_mux_asset_sync' );

// -----------------------------------------------------------------------------
// Composer autoload (optional).
//
// If the user has run `composer install` in this plugin's folder, the vendor/
// autoloader is loaded here so Mux_Client can delegate to mux/mux-php's
// generated SDK (MuxPhp\Api\AssetsApi, MuxPhp\Api\DirectUploadsApi, etc.).
// When vendor/ doesn't exist, the client falls back to its hand-rolled
// wp_remote_request implementation — the plugin works either way.
// -----------------------------------------------------------------------------
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}
define( 'PKWY_MUX_SDK_AVAILABLE', class_exists( '\\MuxPhp\\Api\\AssetsApi' ) );

// -----------------------------------------------------------------------------
// Dependency checks.
// -----------------------------------------------------------------------------

/**
 * Returns array of missing dependencies, or empty array when everything's fine.
 *
 * Salient is a soft dependency for v1 — without it, the Salient-specific
 * VC integrations are no-ops but the rest of the plugin (CPT, upload,
 * shortcode, mux-player rendering) still works.
 */
function pkwy_mux_missing_dependencies() {
	$missing = array();

	if ( ! class_exists( 'ACF' ) && ! function_exists( 'get_field' ) ) {
		$missing[] = 'Advanced Custom Fields Pro';
	}

	if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
		$missing[] = 'PHP 8.1+';
	}

	return $missing;
}

add_action( 'admin_init', 'pkwy_mux_admin_dependency_notice_check' );

function pkwy_mux_admin_dependency_notice_check() {
	$missing = pkwy_mux_missing_dependencies();
	if ( empty( $missing ) ) {
		return;
	}

	add_action(
		'admin_notices',
		function () use ( $missing ) {
			$msg = sprintf(
				/* translators: %s comma-separated dependency list */
				esc_html__( 'PKWY MUX is inactive — the following are required: %s', 'pkwy-mux' ),
				esc_html( implode( ', ', $missing ) )
			);
			echo '<div class="notice notice-error"><p>' . $msg . '</p></div>';
		}
	);
}

// -----------------------------------------------------------------------------
// Boot.
// -----------------------------------------------------------------------------

if ( empty( pkwy_mux_missing_dependencies() ) ) {

	$pkwy_mux_required_files = array(
		'includes/class-extend.php',
		'includes/class-plugin.php',
		'includes/class-capabilities.php',
		'includes/class-cpt-stream.php',
		'includes/class-cpt-stream-playlist.php',
		'includes/class-mux-client.php',
		'includes/class-direct-upload.php',
		'includes/class-webhook-handler.php',
		'includes/class-asset-sync.php',
		'includes/class-salient-theme.php',
		'includes/class-render.php',
		'includes/class-shortcode.php',
		'includes/class-vc-element.php',
		'includes/class-vc-salient-extensions.php',
		'includes/class-background-video.php',
		'includes/class-portfolio.php',
		'includes/class-templates.php',
		'includes/class-transcript.php',
		'includes/class-cost-estimator.php',
		'admin/class-admin.php',
		'admin/class-stream-meta-box.php',
	);

	$pkwy_mux_missing_files = array();
	foreach ( $pkwy_mux_required_files as $rel ) {
		$abs = PKWY_MUX_DIR . $rel;
		if ( ! file_exists( $abs ) ) {
			$pkwy_mux_missing_files[] = $rel;
		} else {
			require_once $abs;
		}
	}

	if ( ! empty( $pkwy_mux_missing_files ) ) {
		// Plugin is installed at the wrong path (typically: bootstrap loose
		// in /plugins/ instead of inside its own /pkwy-mux/ folder). Don't
		// fatal — just tell the admin what's going on.
		add_action(
			'admin_notices',
			function () use ( $pkwy_mux_missing_files ) {
				$expected = '<code>' . esc_html( WP_PLUGIN_DIR . '/pkwy-mux/pkwy-mux.php' ) . '</code>';
				$actual   = '<code>' . esc_html( PKWY_MUX_FILE ) . '</code>';
				echo '<div class="notice notice-error"><p><strong>PKWY MUX installation problem</strong></p>';
				echo '<p>' . wp_kses_post( sprintf(
					/* translators: 1: expected path 2: actual path */
					__( 'The plugin bootstrap was loaded from %2$s but the rest of the plugin files weren\'t found alongside it. Make sure the entire <code>pkwy-mux</code> folder is installed at %1$s, not the bootstrap on its own.', 'pkwy-mux' ),
					$expected,
					$actual
				) ) . '</p>';
				echo '<p>' . esc_html__( 'Missing files:', 'pkwy-mux' ) . ' <code>' . esc_html( implode( ', ', $pkwy_mux_missing_files ) ) . '</code></p>';
				echo '</div>';
			}
		);
	} else {
		add_action(
			'plugins_loaded',
			function () {
				\PKWY_MUX\Plugin::instance()->boot();
			},
			5
		);
	}
}

// -----------------------------------------------------------------------------
// Activation / deactivation.
// -----------------------------------------------------------------------------

register_activation_hook( __FILE__, 'pkwy_mux_activate' );
register_deactivation_hook( __FILE__, 'pkwy_mux_deactivate' );

function pkwy_mux_activate() {
	$cpt1 = PKWY_MUX_DIR . 'includes/class-cpt-stream.php';
	$cpt2 = PKWY_MUX_DIR . 'includes/class-cpt-stream-playlist.php';

	if ( ! file_exists( $cpt1 ) || ! file_exists( $cpt2 ) ) {
		// Surface a clear error during activation rather than a stack trace.
		wp_die(
			esc_html__( 'PKWY MUX is missing files. Make sure the entire pkwy-mux folder is installed at /wp-content/plugins/pkwy-mux/, not just the bootstrap PHP file.', 'pkwy-mux' ),
			esc_html__( 'PKWY MUX activation failed', 'pkwy-mux' ),
			array( 'back_link' => true )
		);
	}

	require_once $cpt1;
	require_once $cpt2;

	\PKWY_MUX\CPT_Stream::register();
	\PKWY_MUX\CPT_Stream_Playlist::register();

	flush_rewrite_rules();

	if ( ! wp_next_scheduled( PKWY_MUX_CRON_SYNC ) ) {
		wp_schedule_event( time() + 300, 'pkwy_mux_five_minutes', PKWY_MUX_CRON_SYNC );
	}
}

function pkwy_mux_deactivate() {
	flush_rewrite_rules();
	$ts = wp_next_scheduled( PKWY_MUX_CRON_SYNC );
	if ( $ts ) {
		wp_unschedule_event( $ts, PKWY_MUX_CRON_SYNC );
	}
}

// Custom 5-minute cron schedule.
add_filter( 'cron_schedules', function ( $schedules ) {
	$schedules['pkwy_mux_five_minutes'] = array(
		'interval' => 5 * MINUTE_IN_SECONDS,
		'display'  => __( 'Every 5 Minutes (PKWY MUX)', 'pkwy-mux' ),
	);
	return $schedules;
} );
