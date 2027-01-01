<?php
/**
 * Stream edit-screen meta box: drives the direct upload UI and
 * shows MUX status/playback info.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stream_Meta_Box {

	public function hooks() {
		add_action( 'add_meta_boxes', array( $this, 'register_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_pkwy_mux_delete_asset', array( $this, 'handle_delete_asset' ) );
		add_action( 'save_post_' . PKWY_MUX_CPT_STREAM, array( $this, 'save_quality_pref' ), 10, 2 );
	}

	/**
	 * Persist the per-stream `video_quality` selection from the meta box. We
	 * only honor it when there is no asset yet (uploading is the only
	 * meaningful time to set it — Mux can't change the tier of an existing
	 * asset). The save hook is wired to the CPT slug so it never fires for
	 * other post types.
	 */
	public function save_quality_pref( $post_id, $post ) {
		if ( ! isset( $_POST['pkwy_mux_quality_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pkwy_mux_quality_nonce'] ) ), 'pkwy_mux_quality_' . (int) $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$asset = (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true );
		if ( '' !== $asset ) {
			// Already on Mux. Mux can't change the quality tier in place;
			// we silently drop the change so editors don't think it took
			// effect.
			return;
		}
		$want = isset( $_POST['pkwy_mux_quality'] ) ? sanitize_key( wp_unslash( $_POST['pkwy_mux_quality'] ) ) : '';
		if ( in_array( $want, array( 'basic', 'plus', 'premium' ), true ) ) {
			update_post_meta( $post_id, PKWY_MUX_META_VIDEO_QUALITY, $want );
		} elseif ( '' === $want ) {
			delete_post_meta( $post_id, PKWY_MUX_META_VIDEO_QUALITY );
		}
	}

	public function register_box() {
		add_meta_box(
			'pkwy_mux_stream_box',
			__( 'MUX Source', 'pkwy-mux' ),
			array( $this, 'render' ),
			PKWY_MUX_CPT_STREAM,
			'normal',
			'high'
		);
	}

	public function render( $post ) {
		if ( ! Capabilities::can_upload() ) {
			echo '<p>' . esc_html__( 'You need upload_files capability to upload to MUX.', 'pkwy-mux' ) . '</p>';
			return;
		}

		$client_configured = ( new Mux_Client() )->is_configured();

		$status     = get_post_meta( $post->ID, PKWY_MUX_META_STATUS, true );
		$playback   = get_post_meta( $post->ID, PKWY_MUX_META_PLAYBACK_ID, true );
		$asset      = get_post_meta( $post->ID, PKWY_MUX_META_ASSET_ID, true );
		$duration   = (float) get_post_meta( $post->ID, PKWY_MUX_META_DURATION, true );
		$aspect     = get_post_meta( $post->ID, PKWY_MUX_META_ASPECT_RATIO, true );
		$max_res    = get_post_meta( $post->ID, PKWY_MUX_META_MAX_RESOLUTION, true );
		$media_type = get_post_meta( $post->ID, PKWY_MUX_META_MEDIA_TYPE, true );
		$filename   = get_post_meta( $post->ID, PKWY_MUX_META_FILENAME, true );
		$error      = get_post_meta( $post->ID, PKWY_MUX_META_ERROR, true );
		$quality    = get_post_meta( $post->ID, PKWY_MUX_META_VIDEO_QUALITY, true );
		$created_at = (int) get_post_meta( $post->ID, PKWY_MUX_META_CREATED_AT, true );
		$tracks_json   = (string) get_post_meta( $post->ID, PKWY_MUX_META_TRACKS, true );
		$tracks        = ( '' !== $tracks_json ) ? json_decode( $tracks_json, true ) : array();
		if ( ! is_array( $tracks ) ) { $tracks = array(); }
		$mp4_support   = (string) get_post_meta( $post->ID, PKWY_MUX_META_MP4_SUPPORT, true );
		$static_status = (string) get_post_meta( $post->ID, PKWY_MUX_META_STATIC_RENDS, true );
		$download_on   = ( '1' === (string) get_post_meta( $post->ID, PKWY_MUX_META_ALLOW_DOWNLOAD, true ) )
			|| in_array( $mp4_support, array( 'standard', 'capped-1080p' ), true );

		// Detect captions-available state for the badge.
		$has_captions = false;
		foreach ( $tracks as $tr ) {
			if ( is_array( $tr ) && isset( $tr['type'] ) && 'text' === $tr['type'] ) {
				$has_captions = true;
				break;
			}
		}

		// MP4 download URL (only meaningful when static_renditions are ready).
		$download_url = '';
		if ( 'ready' === $static_status && '' !== (string) $playback ) {
			$download_url = ( 'audio' === $media_type )
				? 'https://stream.mux.com/' . rawurlencode( (string) $playback ) . '/audio.m4a'
				: 'https://stream.mux.com/' . rawurlencode( (string) $playback ) . '/high.mp4';
		}

		// Build the absolute HLS URL — exposed for the "Copy playback URL"
		// button. We use stream.mux.com (the public CDN) instead of the
		// playback-id-bound dashboard URL.
		$playback_url = ( '' !== (string) $playback )
			? 'https://stream.mux.com/' . rawurlencode( (string) $playback ) . '.m3u8'
			: '';

		// Mux dashboard deep link, if we know the env_id.
		$dashboard_url = '' !== (string) $asset
			? Plugin::dashboard_asset_url( (string) $asset )
			: '';

		// Sync now URL (admin_post handler is in CPT_Stream).
		$sync_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=pkwy_mux_sync_one&post=' . (int) $post->ID ),
			'pkwy_mux_sync_one_' . (int) $post->ID
		);

		// Delete-on-Mux URL.
		$delete_url = ( '' !== (string) $asset )
			? wp_nonce_url(
				admin_url( 'admin-post.php?action=pkwy_mux_delete_asset&post=' . (int) $post->ID ),
				'pkwy_mux_delete_asset_' . (int) $post->ID
			)
			: '';

		include PKWY_MUX_DIR . 'admin/views/meta-box-upload.php';
	}

	public function enqueue( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || PKWY_MUX_CPT_STREAM !== $screen->post_type ) {
			return;
		}

		// MUX Uploader web component (CDN).
		wp_enqueue_script(
			'pkwy-mux-uploader',
			'https://cdn.jsdelivr.net/npm/@mux/mux-uploader',
			array(),
			null,
			true
		);
		// MUX Player web component (for the inline preview after upload).
		wp_enqueue_script(
			'pkwy-mux-player',
			'https://cdn.jsdelivr.net/npm/@mux/mux-player',
			array(),
			null,
			true
		);

		wp_enqueue_style(
			'pkwy-mux-admin',
			PKWY_MUX_URL . 'admin/css/admin.css',
			array(),
			PKWY_MUX_VERSION
		);

		wp_enqueue_script(
			'pkwy-mux-stream-edit',
			PKWY_MUX_URL . 'admin/js/stream-edit.js',
			array(),
			PKWY_MUX_VERSION,
			true
		);

		global $post;
		$post_id = $post ? (int) $post->ID : 0;

		wp_localize_script(
			'pkwy-mux-stream-edit',
			'pkwyMuxStream',
			array(
				'restRoot' => esc_url_raw( rest_url( PKWY_MUX_REST_NS . '/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'postId'   => $post_id,
				'i18n'     => array(
					'preparingUpload'     => __( 'Preparing upload…', 'pkwy-mux' ),
					'uploading'           => __( 'Uploading…', 'pkwy-mux' ),
					'processing'          => __( 'MUX is processing — this can take a minute.', 'pkwy-mux' ),
					'ready'               => __( 'Ready.', 'pkwy-mux' ),
					'errored'             => __( 'Upload failed.', 'pkwy-mux' ),
					'startError'          => __( 'Could not start upload.', 'pkwy-mux' ),
					'copied'              => __( 'Copied to clipboard.', 'pkwy-mux' ),
					'copyFailed'          => __( 'Copy failed — select and copy manually.', 'pkwy-mux' ),
					'confirmDelete'       => __( "This will permanently delete the asset on Mux.\n\nThe Stream post will remain, but its video will no longer play. This cannot be undone.\n\nProceed?", 'pkwy-mux' ),
					'captionsRequesting'  => __( 'Requesting captions…', 'pkwy-mux' ),
					'captionsRequested'   => __( 'Captions requested. Mux will generate them in the next minute or two.', 'pkwy-mux' ),
					'captionsAlready'     => __( 'Captions already exist for this asset.', 'pkwy-mux' ),
					'captionsFailed'      => __( 'Captions request failed.', 'pkwy-mux' ),
					'downloadEnabled'     => __( 'Download enabled. Mux is generating renditions (~1–2 minutes).', 'pkwy-mux' ),
					'downloadDisabled'    => __( 'Download disabled — renditions will be removed on Mux.', 'pkwy-mux' ),
					'captionsAvailable'   => __( 'Available', 'pkwy-mux' ),
					'downloadReady'       => __( 'Ready', 'pkwy-mux' ),
					'downloadPreparing'   => __( 'Preparing', 'pkwy-mux' ),
					'downloadErrored'     => __( 'Errored', 'pkwy-mux' ),
					'thumbCaptured'       => __( 'Thumbnail updated.', 'pkwy-mux' ),
					'thumbReset'          => __( 'Reset to first frame.', 'pkwy-mux' ),
					'thumbNoPlayer'       => __( 'Player not ready yet.', 'pkwy-mux' ),
					'thumbFailed'         => __( 'Failed to update thumbnail.', 'pkwy-mux' ),
				),
			)
		);
	}

	/**
	 * Handle the "Delete asset on Mux" admin_post action. Wipes the asset
	 * on Mux's side via DELETE /video/v1/assets/{id}, then clears the
	 * postmeta that points at it. The Stream post itself is preserved so
	 * the editor can decide whether to re-upload or trash the post.
	 */
	public function handle_delete_asset() {
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		check_admin_referer( 'pkwy_mux_delete_asset_' . $post_id );

		if ( $post_id <= 0 || ! Capabilities::can_edit_stream( $post_id ) ) {
			wp_die( esc_html__( 'Forbidden', 'pkwy-mux' ) );
		}
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			wp_die( esc_html__( 'Not a stream.', 'pkwy-mux' ) );
		}

		$asset_id = (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true );
		if ( '' === $asset_id ) {
			$this->set_notice( 'error', __( 'No Mux asset is associated with this stream — nothing to delete.', 'pkwy-mux' ) );
			$this->bounce_back( $post_id );
		}

		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			$this->set_notice( 'error', __( 'Mux credentials are not configured.', 'pkwy-mux' ) );
			$this->bounce_back( $post_id );
		}

		$others = CPT_Stream::other_streams_using( $asset_id, $post_id );
		if ( array() !== $others ) {
			$this->set_notice( 'error', null === $others
				? __( 'Nothing was deleted: could not check whether another stream uses this video. Please try again.', 'pkwy-mux' )
				/* translators: %s stream titles */
				: sprintf( __( 'Nothing was deleted: this video is also used by %s.', 'pkwy-mux' ), CPT_Stream::stream_names( $others ) )
			);
			$this->bounce_back( $post_id );
		}

		$resp = $client->delete_asset( $asset_id );
		if ( is_wp_error( $resp ) ) {
			$data   = $resp->get_error_data();
			$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 0;
			// 404 = already gone on Mux's side. Treat as success and clear local meta.
			if ( 404 !== $status ) {
				$this->set_notice( 'error', sprintf(
					/* translators: %s error message */
					__( 'Mux returned an error: %s', 'pkwy-mux' ),
					$resp->get_error_message()
				) );
				$this->bounce_back( $post_id );
			}
		}

		// Clear local references — keep the post itself.
		delete_post_meta( $post_id, PKWY_MUX_META_ASSET_ID );
		delete_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID );
		delete_post_meta( $post_id, PKWY_MUX_META_UPLOAD_ID );
		delete_post_meta( $post_id, PKWY_MUX_META_DURATION );
		delete_post_meta( $post_id, PKWY_MUX_META_ASPECT_RATIO );
		delete_post_meta( $post_id, PKWY_MUX_META_MAX_RESOLUTION );
		delete_post_meta( $post_id, PKWY_MUX_META_VIDEO_QUALITY );
		delete_post_meta( $post_id, PKWY_MUX_META_CREATED_AT );
		delete_post_meta( $post_id, PKWY_MUX_META_STATUS );
		delete_post_meta( $post_id, PKWY_MUX_META_ERROR );
		do_action( 'pkwy_mux_stream_deleted', $post_id, $asset_id, 'admin' );

		$this->set_notice( 'success', sprintf(
			/* translators: %s asset id */
			__( 'Mux asset %s deleted. Stream post preserved.', 'pkwy-mux' ),
			$asset_id
		) );
		$this->bounce_back( $post_id );
	}

	private function set_notice( $type, $message ) {
		set_transient(
			'pkwy_mux_admin_notice_' . get_current_user_id(),
			array( 'type' => $type, 'message' => $message ),
			60
		);
	}

	private function bounce_back( $post_id ) {
		$ref = wp_get_referer();
		if ( ! $ref ) {
			$ref = admin_url( 'post.php?action=edit&post=' . (int) $post_id );
		}
		wp_safe_redirect( $ref );
		exit;
	}
}
