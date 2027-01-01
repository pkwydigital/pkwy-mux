<?php
/**
 * Direct upload REST endpoints.
 *
 * Browser flow:
 *   1. User opens a Stream edit screen → meta box renders <mux-uploader endpoint="..." />
 *   2. JS POSTs to /pkwy-mux/v1/create-upload — server creates a Mux Direct Upload
 *      and replies with the signed Mux URL. Returned URL is what mux-uploader
 *      PUTs the bytes to (directly to Mux storage; we don't proxy bytes).
 *   3. On client-side success, JS POSTs to /pkwy-mux/v1/attach to flip the
 *      post status from auto-draft to draft/publish per settings.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Direct_Upload {

	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {

		register_rest_route(
			PKWY_MUX_REST_NS,
			'/create-upload',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_upload' ),
				'permission_callback' => array( $this, 'permission_upload' ),
				'args'                => array(
					'post_id'   => array( 'type' => 'integer', 'required' => false ),
					'filename'  => array( 'type' => 'string',  'required' => false ),
					'title'     => array( 'type' => 'string',  'required' => false ),
				),
			)
		);

		register_rest_route(
			PKWY_MUX_REST_NS,
			'/attach',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'attach' ),
				'permission_callback' => array( $this, 'permission_upload' ),
				'args'                => array(
					'post_id'  => array( 'type' => 'integer', 'required' => true ),
					'filename' => array( 'type' => 'string',  'required' => false ),
				),
			)
		);

		register_rest_route(
			PKWY_MUX_REST_NS,
			'/stream/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_stream_status' ),
				'permission_callback' => array( $this, 'permission_upload' ),
			)
		);

		// Captions: trigger Mux's auto-generated captions workflow.
		register_rest_route(
			PKWY_MUX_REST_NS,
			'/stream/(?P<id>\d+)/captions',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_captions' ),
				'permission_callback' => array( $this, 'permission_upload' ),
				'args'                => array(
					'language_code' => array( 'type' => 'string', 'required' => false ),
				),
			)
		);

		// MP4 download support: toggle static renditions on/off.
		register_rest_route(
			PKWY_MUX_REST_NS,
			'/stream/(?P<id>\d+)/mp4-support',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_mp4_support' ),
				'permission_callback' => array( $this, 'permission_upload' ),
				'args'                => array(
					'enabled' => array( 'type' => 'boolean', 'required' => true ),
				),
			)
		);

		// Thumbnail frame picker: persist time + fit + animated flag for the
		// poster image. Mux generates the actual thumbnail on demand from
		// the Image API — no asset re-encoding required.
		register_rest_route(
			PKWY_MUX_REST_NS,
			'/stream/(?P<id>\d+)/thumbnail',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_thumbnail' ),
				'permission_callback' => array( $this, 'permission_upload' ),
				'args'                => array(
					'time'     => array( 'type' => 'number',  'required' => false ),
					'fit_mode' => array( 'type' => 'string',  'required' => false ),
					'animated' => array( 'type' => 'boolean', 'required' => false ),
				),
			)
		);
	}

	/**
	 * Mux quality tier and the WordPress status a new stream gets.
	 *
	 * @return array{video_quality:string, post_status:string}
	 */
	public static function upload_settings( $post_id ) {
		$tiers    = array( 'basic', 'plus', 'premium' );
		$statuses = array( 'draft', 'publish' );
		$saved    = Plugin::settings();
		$override = (string) get_post_meta( $post_id, PKWY_MUX_META_VIDEO_QUALITY, true );
		$quality  = in_array( $override, $tiers, true )
			? $override
			: ( isset( $saved['default_video_quality'] ) ? (string) $saved['default_video_quality'] : 'basic' );
		$status   = isset( $saved['default_post_status'] ) && in_array( $saved['default_post_status'], $statuses, true ) ? $saved['default_post_status'] : 'draft';

		$settings = array( 'video_quality' => $quality, 'post_status' => $status );
		$new      = apply_filters( 'pkwy_mux_upload_settings', $settings, (int) $post_id );
		if ( isset( $new['video_quality'] ) && in_array( $new['video_quality'], $tiers, true ) ) {
			$settings['video_quality'] = $new['video_quality'];
		}
		if ( isset( $new['post_status'] ) && in_array( $new['post_status'], $statuses, true ) ) {
			$settings['post_status'] = $new['post_status'];
		}
		return $settings;
	}

	/** Language code for generated captions, 'en' unless a filter says otherwise. */
	public static function caption_language( $post_id ) {
		$lang = apply_filters( 'pkwy_mux_caption_language', 'en', (int) $post_id );
		return is_string( $lang ) && preg_match( '/^[a-z]{2,3}(-[a-z0-9]+)*$/i', $lang ) ? $lang : 'en';
	}

	/** "English", or the code in capitals where PHP cannot name the language. */
	public static function language_name( $lang ) {
		if ( 'en' === $lang ) {
			return 'English';
		}
		$name = function_exists( 'locale_get_display_language' ) ? (string) locale_get_display_language( $lang, 'en' ) : '';
		return '' !== $name && $name !== $lang ? $name : strtoupper( $lang );
	}

	/** The track's name in the player's captions menu. */
	public static function caption_name( $lang ) {
		return self::language_name( $lang ) . ' (auto-generated)';
	}

	public function permission_upload( WP_REST_Request $req ) {
		if ( ! Capabilities::can_upload() ) {
			return new WP_Error( 'pkwy_mux_forbidden', __( 'You need upload_files capability.', 'pkwy-mux' ), array( 'status' => 403 ) );
		}
		// Any stream the request names must be one this user may edit.
		foreach ( array( 'id', 'post_id' ) as $key ) {
			$post_id = (int) $req->get_param( $key );
			if ( $post_id > 0 && ! Capabilities::can_edit_stream( $post_id ) ) {
				return new WP_Error( 'pkwy_mux_forbidden', __( 'You cannot edit this stream.', 'pkwy-mux' ), array( 'status' => 403 ) );
			}
		}
		// REST nonce check is handled by WP automatically when X-WP-Nonce
		// header is sent; we additionally accept the wp_rest cookie auth.
		return true;
	}

	public function create_upload( WP_REST_Request $req ) {
		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			return new WP_Error( 'pkwy_mux_unconfigured', __( 'MUX credentials are not set.', 'pkwy-mux' ), array( 'status' => 503 ) );
		}

		$post_id = (int) $req->get_param( 'post_id' );

		// Create the post if we don't have one (auto-draft becomes a real
		// stream as soon as the upload completes).
		if ( $post_id <= 0 ) {
			$title    = (string) $req->get_param( 'title' );
			$filename = (string) $req->get_param( 'filename' );
			if ( '' === $title ) {
				$title = '' !== $filename ? $filename : __( 'Untitled stream', 'pkwy-mux' );
			}
			$new_id = wp_insert_post(
				array(
					'post_type'   => PKWY_MUX_CPT_STREAM,
					'post_status' => 'auto-draft',
					'post_title'  => sanitize_text_field( $title ),
				),
				true
			);
			if ( is_wp_error( $new_id ) ) {
				return $new_id;
			}
			$post_id = (int) $new_id;
		} else {
			if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
				return new WP_Error( 'pkwy_mux_wrong_type', __( 'post_id must reference a Stream.', 'pkwy-mux' ), array( 'status' => 400 ) );
			}
		}

		// Tentative media-type from filename so meta box previews don't
		// flicker before the webhook arrives.
		$filename = (string) $req->get_param( 'filename' );
		if ( '' !== $filename ) {
			update_post_meta( $post_id, PKWY_MUX_META_FILENAME, sanitize_file_name( $filename ) );
			update_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, CPT_Stream::media_type_from_filename( $filename ) );
		}

		// Create the Mux Direct Upload with passthrough = post_id so we can
		// tell which stream an upload was for when two share a video.
		// Per-stream override > plugin default > Mux account default. The
		// per-stream value is set by Stream_Meta_Box's quality dropdown
		// before the upload runs.
		$origin   = home_url();
		$quality  = self::upload_settings( $post_id )['video_quality'];
		$upload   = $client->create_direct_upload( $origin, 'public', (string) $post_id, $quality );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}

		$upload_id = isset( $upload['id'] )  ? sanitize_text_field( $upload['id'] )  : '';
		$upload_url = isset( $upload['url'] ) ? esc_url_raw( $upload['url'] )         : '';
		if ( '' === $upload_id || '' === $upload_url ) {
			return new WP_Error( 'pkwy_mux_bad_response', __( 'Mux returned an unexpected response.', 'pkwy-mux' ), array( 'status' => 502 ) );
		}

		update_post_meta( $post_id, PKWY_MUX_META_UPLOAD_ID, $upload_id );
		update_post_meta( $post_id, PKWY_MUX_META_STATUS, 'waiting' );

		return rest_ensure_response(
			array(
				'post_id'    => $post_id,
				'upload_id'  => $upload_id,
				'url'        => $upload_url,
			)
		);
	}

	public function attach( WP_REST_Request $req ) {
		$post_id = (int) $req->get_param( 'post_id' );
		if ( $post_id <= 0 || PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			return new WP_Error( 'pkwy_mux_wrong_type', __( 'post_id must reference a Stream.', 'pkwy-mux' ), array( 'status' => 400 ) );
		}

		// If the JS captured a filename (most reliably during uploadstart from
		// the upchunk instance) and we don't already have one, store it now.
		$incoming_name = (string) $req->get_param( 'filename' );
		if ( '' !== $incoming_name ) {
			$existing = (string) get_post_meta( $post_id, PKWY_MUX_META_FILENAME, true );
			if ( '' === $existing ) {
				$incoming_name = sanitize_file_name( $incoming_name );
				update_post_meta( $post_id, PKWY_MUX_META_FILENAME, $incoming_name );
				// Update the tentative media_type if we hadn't pinned one.
				$mt = (string) get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true );
				if ( '' === $mt ) {
					update_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, CPT_Stream::media_type_from_filename( $incoming_name ) );
				}
			}
		}

		$new_status = self::upload_settings( $post_id )['post_status'];

		// Only flip from auto-draft so we don't clobber a manually-set status.
		$current = get_post_status( $post_id );
		if ( 'auto-draft' === $current ) {
			wp_update_post( array(
				'ID'          => $post_id,
				'post_status' => $new_status,
			) );
		}

		return rest_ensure_response( array(
			'post_id' => $post_id,
			'status'  => get_post_status( $post_id ),
		) );
	}

	public function get_stream_status( WP_REST_Request $req ) {
		$post_id = (int) $req['id'];
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			return new WP_Error( 'pkwy_mux_not_found', __( 'Not found.', 'pkwy-mux' ), array( 'status' => 404 ) );
		}

		// Lazy refresh: if status is still preparing/waiting and last touch
		// was a while ago, hit the API.
		$status = get_post_meta( $post_id, PKWY_MUX_META_STATUS, true );
		if ( in_array( $status, array( 'waiting', 'asset_created', 'preparing' ), true ) ) {
			Asset_Sync::sync_one( $post_id );
		}

		// Surface tracks + a derived has_captions boolean so the JS can flip
		// the "Captions: Available" badge live (without parsing JSON in the
		// browser).
		$tracks_json = (string) get_post_meta( $post_id, PKWY_MUX_META_TRACKS, true );
		$tracks      = ( '' !== $tracks_json ) ? json_decode( $tracks_json, true ) : array();
		if ( ! is_array( $tracks ) ) { $tracks = array(); }
		$has_captions = false;
		foreach ( $tracks as $tr ) {
			if ( is_array( $tr ) && isset( $tr['type'] ) && 'text' === $tr['type'] ) {
				$has_captions = true;
				break;
			}
		}

		return rest_ensure_response( array(
			'post_id'         => $post_id,
			'status'          => get_post_meta( $post_id, PKWY_MUX_META_STATUS, true ),
			'asset_id'        => get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true ),
			'playback_id'     => get_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, true ),
			'media_type'      => get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true ),
			'duration'        => (float) get_post_meta( $post_id, PKWY_MUX_META_DURATION, true ),
			'aspect_ratio'    => get_post_meta( $post_id, PKWY_MUX_META_ASPECT_RATIO, true ),
			'max_resolution'  => get_post_meta( $post_id, PKWY_MUX_META_MAX_RESOLUTION, true ),
			'filename'        => get_post_meta( $post_id, PKWY_MUX_META_FILENAME, true ),
			'error'           => get_post_meta( $post_id, PKWY_MUX_META_ERROR, true ),
			'mp4_support'     => get_post_meta( $post_id, PKWY_MUX_META_MP4_SUPPORT, true ),
			'static_renditions_status' => get_post_meta( $post_id, PKWY_MUX_META_STATIC_RENDS, true ),
			'has_captions'    => $has_captions,
			'tracks'          => $tracks,
		) );
	}

	/**
	 * POST /stream/{id}/captions — kicks off Mux auto-captioning. Idempotent
	 * on the WP side: if a generated_vod track already exists for this
	 * language we return it instead of creating another. Mux itself will
	 * also reject duplicates.
	 */
	public function create_captions( WP_REST_Request $req ) {
		$post_id = (int) $req['id'];
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			return new WP_Error( 'pkwy_mux_not_found', __( 'Not found.', 'pkwy-mux' ), array( 'status' => 404 ) );
		}
		$asset_id = (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true );
		if ( '' === $asset_id ) {
			return new WP_Error( 'pkwy_mux_no_asset', __( 'No Mux asset on this stream.', 'pkwy-mux' ), array( 'status' => 409 ) );
		}

		$lang   = (string) $req->get_param( 'language_code' );
		if ( '' === $lang ) { $lang = self::caption_language( $post_id ); }

		// Don't double-create. Walk persisted tracks for an existing
		// generated_vod entry in the requested language.
		$tracks_json = (string) get_post_meta( $post_id, PKWY_MUX_META_TRACKS, true );
		if ( '' !== $tracks_json ) {
			$tracks = json_decode( $tracks_json, true );
			if ( is_array( $tracks ) ) {
				foreach ( $tracks as $tr ) {
					if ( is_array( $tr )
						&& isset( $tr['type'], $tr['text_source'], $tr['language_code'] )
						&& 'text' === $tr['type']
						&& 'generated_vod' === $tr['text_source']
						&& strtolower( (string) $tr['language_code'] ) === strtolower( $lang )
					) {
						return rest_ensure_response( array(
							'post_id' => $post_id,
							'note'    => 'already-exists',
							'track'   => $tr,
						) );
					}
				}
			}
		}

		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			return new WP_Error( 'pkwy_mux_unconfigured', __( 'MUX credentials are not set.', 'pkwy-mux' ), array( 'status' => 503 ) );
		}
		$resp = $client->create_generated_captions_track( $asset_id, $lang, self::caption_name( $lang ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		return rest_ensure_response( array(
			'post_id' => $post_id,
			'note'    => 'requested',
			'track'   => $resp,
		) );
	}

	/**
	 * POST /stream/{id}/mp4-support — toggles MP4 static renditions for
	 * downloadable copies of this asset. `enabled=true` requests `standard`
	 * renditions (Mux picks rungs based on the master); `enabled=false`
	 * deletes the renditions on Mux's side.
	 */
	public function set_mp4_support( WP_REST_Request $req ) {
		$post_id = (int) $req['id'];
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			return new WP_Error( 'pkwy_mux_not_found', __( 'Not found.', 'pkwy-mux' ), array( 'status' => 404 ) );
		}
		$asset_id = (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true );
		if ( '' === $asset_id ) {
			return new WP_Error( 'pkwy_mux_no_asset', __( 'No Mux asset on this stream.', 'pkwy-mux' ), array( 'status' => 409 ) );
		}

		$enabled = (bool) $req->get_param( 'enabled' );
		$want    = $enabled ? 'standard' : 'none';
		// For audio-only assets Mux requires a different rendition tier.
		if ( $enabled && 'audio' === (string) get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true ) ) {
			// Audio assets: standard renditions still produce an .m4a audio
			// download. No special tier needed.
			$want = 'standard';
		}

		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			return new WP_Error( 'pkwy_mux_unconfigured', __( 'MUX credentials are not set.', 'pkwy-mux' ), array( 'status' => 503 ) );
		}
		$resp = $client->set_mp4_support( $asset_id, $want );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		update_post_meta( $post_id, PKWY_MUX_META_MP4_SUPPORT, $want );
		update_post_meta( $post_id, PKWY_MUX_META_ALLOW_DOWNLOAD, $enabled ? '1' : '' );

		return rest_ensure_response( array(
			'post_id'     => $post_id,
			'mp4_support' => $want,
			'enabled'     => $enabled,
		) );
	}

	/**
	 * POST /stream/{id}/thumbnail — persist the thumbnail-picker selection
	 * (time, fit_mode, animated). The Mux Image API serves the actual
	 * image on demand, so there's nothing to call on Mux's side here —
	 * we just save the URL parameters.
	 */
	public function set_thumbnail( WP_REST_Request $req ) {
		$post_id = (int) $req['id'];
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			return new WP_Error( 'pkwy_mux_not_found', __( 'Not found.', 'pkwy-mux' ), array( 'status' => 404 ) );
		}

		// Time. null|missing → leave existing alone. 0 → reset to first frame.
		$time_param = $req->get_param( 'time' );
		if ( null !== $time_param ) {
			$t = max( 0, (float) $time_param );
			update_post_meta( $post_id, PKWY_MUX_META_THUMB_TIME, $t );
		}

		// Fit mode.
		$fit_param = $req->get_param( 'fit_mode' );
		if ( null !== $fit_param ) {
			$valid = array( '', 'preserve', 'stretch', 'crop', 'smartcrop', 'pad' );
			$fit   = in_array( (string) $fit_param, $valid, true ) ? (string) $fit_param : '';
			if ( '' === $fit ) {
				delete_post_meta( $post_id, PKWY_MUX_META_THUMB_FIT );
			} else {
				update_post_meta( $post_id, PKWY_MUX_META_THUMB_FIT, $fit );
			}
		}

		// Animated.
		$anim_param = $req->get_param( 'animated' );
		if ( null !== $anim_param ) {
			update_post_meta( $post_id, PKWY_MUX_META_THUMB_ANIMATED, $anim_param ? '1' : '' );
		}

		$pb = (string) get_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, true );
		return rest_ensure_response( array(
			'post_id'      => $post_id,
			'time'         => Render::stream_thumb_time( $post_id ),
			'fit_mode'     => Render::stream_thumb_fit( $post_id ),
			'animated'     => Render::stream_thumb_animated( $post_id ),
			'preview_url'  => '' !== $pb ? Render::mux_thumbnail_url( $pb, array(
				'width'    => 600,
				'time'     => Render::stream_thumb_time( $post_id ),
				'fit_mode' => Render::stream_thumb_fit( $post_id ),
				'animated' => Render::stream_thumb_animated( $post_id ),
			) ) : '',
		) );
	}
}
