<?php
/**
 * Plugin admin: settings page (Streams → Settings).
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . PKWY_MUX_BASENAME, array( $this, 'plugin_action_links' ) );
		add_action( 'wp_ajax_pkwy_mux_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'admin_post_pkwy_mux_clear_webhook_log', array( $this, 'handle_clear_log' ) );
	}

	public function handle_clear_log() {
		check_admin_referer( 'pkwy_mux_clear_webhook_log' );
		if ( ! Capabilities::can_manage() ) {
			wp_die( esc_html__( 'Forbidden', 'pkwy-mux' ) );
		}
		Webhook_Handler::clear_log();
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM . '&page=pkwy-mux-settings&tab=diagnostics' ) );
		exit;
	}

	public function admin_menu() {
		add_submenu_page(
			'edit.php?post_type=' . PKWY_MUX_CPT_STREAM,
			__( 'PKWY MUX Settings', 'pkwy-mux' ),
			__( 'Settings', 'pkwy-mux' ),
			Capabilities::MANAGE,
			'pkwy-mux-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'pkwy_mux_settings_group',
			PKWY_MUX_OPT_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	public function sanitize( $input ) {
		$current = Plugin::settings();
		$out     = $current;

		if ( isset( $input['mux_token_id'] ) ) {
			$out['mux_token_id'] = sanitize_text_field( wp_unslash( $input['mux_token_id'] ) );
		}

		// Token secret: only overwrite if the user typed something new
		// (the field is blank-by-default to avoid leaking the value into the
		// rendered HTML).
		if ( isset( $input['mux_token_secret'] ) && '' !== trim( (string) $input['mux_token_secret'] ) ) {
			$out['mux_token_secret'] = Mux_Client::encrypt( sanitize_text_field( wp_unslash( $input['mux_token_secret'] ) ) );
		}

		if ( isset( $input['mux_env_key'] ) ) {
			$out['mux_env_key'] = sanitize_text_field( wp_unslash( $input['mux_env_key'] ) );
		}

		if ( isset( $input['webhook_secret'] ) && '' !== trim( (string) $input['webhook_secret'] ) ) {
			$out['webhook_secret'] = sanitize_text_field( wp_unslash( $input['webhook_secret'] ) );
		}

		if ( isset( $input['default_post_status'] ) ) {
			$status = sanitize_key( $input['default_post_status'] );
			$out['default_post_status'] = in_array( $status, array( 'draft', 'publish' ), true ) ? $status : 'draft';
		}

		if ( isset( $input['default_bg_max_resolution'] ) ) {
			$res = sanitize_key( $input['default_bg_max_resolution'] );
			$valid = array( '', '270p', '360p', '480p', '540p', '720p', '1080p', '1440p', '2160p' );
			$out['default_bg_max_resolution'] = in_array( $res, $valid, true ) ? $res : '1080p';
		}

		if ( isset( $input['default_video_quality'] ) ) {
			$q = sanitize_key( $input['default_video_quality'] );
			$out['default_video_quality'] = in_array( $q, array( 'basic', 'plus', 'premium' ), true ) ? $q : 'basic';
		}

		if ( isset( $input['show_transcript_title'] ) ) {
			$out['show_transcript_title'] = '0' === (string) $input['show_transcript_title'] ? '0' : '1';
		}

		return $out;
	}

	public function render_settings_page() {
		if ( ! Capabilities::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pkwy-mux' ) );
		}
		include PKWY_MUX_DIR . 'admin/views/settings.php';
	}

	public function plugin_action_links( $links ) {
		$url = admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM . '&page=pkwy-mux-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'pkwy-mux' ) . '</a>' );
		return $links;
	}

	public function admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'pkwy-mux-settings' ) ) {
			return;
		}
		wp_enqueue_style(
			'pkwy-mux-admin',
			PKWY_MUX_URL . 'admin/css/admin.css',
			array(),
			PKWY_MUX_VERSION
		);
		wp_enqueue_script(
			'pkwy-mux-settings',
			PKWY_MUX_URL . 'admin/js/settings.js',
			array( 'jquery' ),
			PKWY_MUX_VERSION,
			true
		);
		wp_localize_script(
			'pkwy-mux-settings',
			'pkwyMuxSettings',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pkwy_mux_test_connection' ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'pkwy-mux' ),
					'ok'      => __( 'Connection OK', 'pkwy-mux' ),
					'fail'    => __( 'Failed', 'pkwy-mux' ),
				),
			)
		);
	}

	public function ajax_test_connection() {
		check_ajax_referer( 'pkwy_mux_test_connection', 'nonce' );
		if ( ! Capabilities::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'pkwy-mux' ) ), 403 );
		}
		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Save credentials before testing.', 'pkwy-mux' ) ) );
		}
		$resp = $client->request( 'GET', '/video/v1/assets?limit=1' );
		if ( is_wp_error( $resp ) ) {
			$data    = $resp->get_error_data();
			$status  = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 0;
			$body    = ( is_array( $data ) && isset( $data['body'] ) )   ? $data['body'] : null;
			$hint    = '';
			if ( 401 === $status ) {
				$hint = __( 'Mux returned 401 Unauthorized. The Token ID + Secret pair stored here doesn\'t match what Mux expects. Re-enter both on the General tab and confirm in the Mux dashboard that the token has Video read permission and hasn\'t been revoked.', 'pkwy-mux' );
			} elseif ( 403 === $status ) {
				$hint = __( 'Mux returned 403 Forbidden. The token authenticates but lacks Video read permission.', 'pkwy-mux' );
			} elseif ( 0 === $status ) {
				$hint = __( 'No HTTP response from Mux. Network egress to api.mux.com may be blocked.', 'pkwy-mux' );
			}
			wp_send_json_error( array(
				'message' => $resp->get_error_message(),
				'status'  => $status,
				'hint'    => $hint,
				'body'    => is_array( $body ) ? $body : null,
			) );
		}
		wp_send_json_success( array( 'message' => __( 'Mux API reachable — credentials valid.', 'pkwy-mux' ) ) );
	}
}
