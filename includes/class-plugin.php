<?php
/**
 * Top-level plugin orchestrator.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Here as well as in the main file, so a hand upload that is half done still loads.
require_once __DIR__ . '/class-extend.php';

class Plugin {

	private static $instance = null;

	public $cpt_stream;
	public $cpt_stream_playlist;
	public $admin;
	public $meta_box;
	public $direct_upload;
	public $webhook;
	public $asset_sync;
	public $shortcode;
	public $vc_element;
	public $vc_salient_ext;
	public $background_video;
	public $portfolio;
	public $templates;
	public $transcript;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot() {
		// Tell ACF where our JSON field group definitions live.
		add_filter( 'acf/settings/load_json', array( $this, 'acf_json_load_path' ) );

		// CPTs + taxonomies.
		$this->cpt_stream          = new CPT_Stream();
		$this->cpt_stream_playlist = new CPT_Stream_Playlist();
		$this->cpt_stream->hooks();
		$this->cpt_stream_playlist->hooks();

		// Admin (settings page, capabilities filter).
		if ( is_admin() ) {
			$this->admin    = new Admin();
			$this->meta_box = new Stream_Meta_Box();
			$this->admin->hooks();
			$this->meta_box->hooks();
		}

		// REST endpoints — direct upload + webhook.
		$this->direct_upload = new Direct_Upload();
		$this->webhook       = new Webhook_Handler();
		$this->direct_upload->hooks();
		$this->webhook->hooks();

		// Cron poll fallback.
		$this->asset_sync = new Asset_Sync();
		$this->asset_sync->hooks();

		// Shortcodes + WPBakery element.
		$this->shortcode  = new Shortcode();
		$this->vc_element = new VC_Element();
		$this->shortcode->hooks();
		$this->vc_element->hooks();

		// Salient-native extensions: vc_row / full_width_section / nectar_video_lightbox.
		$this->vc_salient_ext = new VC_Salient_Extensions();
		$this->vc_salient_ext->hooks();

		// Random background pool for rows.
		self::boot_randomizer();

		// Page header + Nectar slider background-video swap.
		$this->background_video = new Background_Video();
		$this->background_video->hooks();

		// Salient Portfolio CPT — Stream picker on each portfolio post +
		// override of nectar_portfolio_video_popup_link(). The function
		// override itself is loaded at file-include time from
		// includes/portfolio-popup-fn.php (so we have a chance of winning
		// the function_exists() race against Salient's own helpers.php).
		$this->portfolio = new Portfolio();
		$this->portfolio->hooks();

		// Single + archive page templates for the Stream CPT.
		$this->templates = new Templates();
		$this->templates->hooks();

		// Stream Transcript — accessible expand/collapse renderer for the
		// per-stream `pkwy_stream_transcript` ACF field. Surfaces as both a
		// shortcode and a WPBakery element. WCAG 1.2.1.
		$this->transcript = new Transcript();
		$this->transcript->hooks();

		// Public assets bootstrap (player.css/js) — registered now, enqueued on demand.
		add_action( 'wp_enqueue_scripts', array( $this, 'register_public_assets' ) );
		// Also register early so REST/admin contexts can enqueue if needed.
		add_action( 'init', array( $this, 'register_public_assets' ) );
	}

	/**
	 * True when the request can actually display page-builder edit UI:
	 * wp-admin (backend editor + the admin-ajax calls that render VC forms)
	 * or WPBakery's front-end editor. Used to skip building stream dropdown
	 * choice lists on regular front-end requests, where vc_before_init fires
	 * but nobody ever sees the dropdowns.
	 *
	 * @return bool
	 */
	public static function is_editor_context() {
		if ( is_admin() ) {
			return true;
		}
		if ( function_exists( 'vc_is_inline' ) && vc_is_inline() ) {
			return true;
		}
		return false;
	}

	/**
	 * Start the built-in background randomizer, unless the old standalone
	 * plugin is active: both would add the same field and inject two videos.
	 */
	public static function boot_randomizer() {
		if ( defined( 'PKWY_MUX_RAND_VERSION' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'standalone_randomizer_notice' ) );
			return;
		}
		require_once PKWY_MUX_DIR . 'includes/randomizer/class-plugin.php';
		require_once PKWY_MUX_DIR . 'includes/randomizer/class-vc-extensions.php';
		\PKWY_MUX_RAND\Plugin::instance()->boot();
	}

	public static function standalone_randomizer_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'PKWY MUX now includes the Background Randomizer. You can deactivate and delete the separate "PKWY MUX Background Randomizer" plugin; your rows keep their streams.', 'pkwy-mux' ) . '</p></div>';
	}

	/**
	 * Returns the saved settings array.
	 *
	 * @return array
	 */
	public static function settings() {
		$opt = get_option( PKWY_MUX_OPT_KEY );
		if ( ! is_array( $opt ) ) {
			return array(
				'mux_token_id'      => '',
				'mux_token_secret'  => '',
				'mux_env_key'       => '',
				'webhook_secret'    => '',
				'default_post_status' => 'draft',
				'show_transcript_title' => '1',
			);
		}
		return wp_parse_args( $opt, array(
			'mux_token_id'              => '',
			'mux_token_secret'          => '',
			'mux_env_key'               => '',
			'mux_env_id'                => '',  // captured from first webhook
			'mux_env_name'              => '',
			'webhook_secret'            => '',
			'default_post_status'       => 'draft',
			'default_bg_max_resolution' => '1080p',
			'default_video_quality'     => 'basic',
			'show_transcript_title'     => '1',
		) );
	}

	/**
	 * Build a Mux dashboard URL that lands on a specific asset (when we know
	 * the env_id) or on the dashboard home (when we don't).
	 */
	public static function dashboard_asset_url( $asset_id = '' ) {
		$settings = self::settings();
		$env_id   = isset( $settings['mux_env_id'] ) ? trim( (string) $settings['mux_env_id'] ) : '';
		$asset_id = trim( (string) $asset_id );

		if ( '' !== $env_id && '' !== $asset_id ) {
			return 'https://dashboard.mux.com/environments/' . rawurlencode( $env_id ) . '/video/assets/' . rawurlencode( $asset_id );
		}
		if ( '' !== $env_id ) {
			return 'https://dashboard.mux.com/environments/' . rawurlencode( $env_id ) . '/video/assets';
		}
		return 'https://dashboard.mux.com/';
	}

	/**
	 * Allowed resolution values, matching Mux's published list.
	 */
	public static function resolution_choices() {
		return array(
			''      => __( '— No constraint (Mux auto) —', 'pkwy-mux' ),
			'270p'  => '270p',
			'360p'  => '360p',
			'480p'  => '480p',
			'540p'  => '540p',
			'720p'  => '720p',
			'1080p' => '1080p',
			'1440p' => '1440p (2K)',
			'2160p' => '2160p (4K)',
		);
	}

	public function acf_json_load_path( $paths ) {
		$paths[] = PKWY_MUX_DIR . 'acf-json';
		return $paths;
	}

	public function register_public_assets() {
		if ( ! wp_script_is( 'pkwy-mux-player', 'registered' ) ) {
			// Mux Player web component — vendored locally (public/js/vendor/,
			// pinned 3.13.0) so playback has no external CDN dependency.
			wp_register_script(
				'pkwy-mux-player',
				PKWY_MUX_URL . 'public/js/vendor/mux-player.min.js',
				array(),
				'3.13.0',
				true
			);
		}

		if ( ! wp_script_is( 'pkwy-mux-hls', 'registered' ) ) {
			// HLS.js — used to attach MUX HLS playlists to native <video>
			// elements for row/page-header backgrounds. Same pattern Salient
			// itself uses for video backgrounds. Native HLS is preferred
			// (Safari) and we fall back to HLS.js everywhere else.
			// Vendored locally (public/js/vendor/, pinned 1.5.x).
			wp_register_script(
				'pkwy-mux-hls',
				PKWY_MUX_URL . 'public/js/vendor/hls.min.js',
				array(),
				'1.5',
				true
			);
		}

		if ( ! wp_style_is( 'pkwy-mux-player-css', 'registered' ) ) {
			wp_register_style(
				'pkwy-mux-player-css',
				PKWY_MUX_URL . 'public/css/player.css',
				array(),
				PKWY_MUX_VERSION
			);
		}

		if ( ! wp_script_is( 'pkwy-mux-public', 'registered' ) ) {
			// NO dependency on pkwy-mux-player. The glue script is needed by
			// three different things, and only one of them uses the web
			// component: background videos are plain <video> + HLS.js, and the
			// carousel is markup + our own JS. Declaring the dependency made
			// every page that enqueued this one also download the 287 KB
			// mux-player bundle, including the home page, which has no
			// <mux-player> on it at all. Each path that actually renders a
			// <mux-player> enqueues pkwy-mux-player itself through
			// Render::enqueue_player_assets(), which Render::stream() and the
			// Salient lightbox rewrite both call.
			wp_register_script(
				'pkwy-mux-public',
				PKWY_MUX_URL . 'public/js/player.js',
				array(),
				PKWY_MUX_VERSION,
				true
			);
		}
	}
}
