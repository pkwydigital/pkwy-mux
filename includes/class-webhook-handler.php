<?php
/**
 * MUX webhook receiver — verifies signature, routes events to postmeta updates.
 *
 * Supported events:
 *   video.upload.created           → no-op (we already have the upload row)
 *   video.upload.asset_created     → save asset_id, status = asset_created
 *   video.upload.errored           → status = errored, save error message
 *   video.upload.cancelled         → status = errored
 *   video.asset.created            → status = preparing
 *   video.asset.ready              → save playback_id + duration + aspect ratio + max_resolution; derive media_type; status = ready
 *   video.asset.errored            → status = errored
 *   video.asset.deleted            → status = errored ("asset deleted")
 *
 * Events are matched to a stream by upload ID or asset ID, never by post number
 * alone. See resolve_post_id().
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

class Webhook_Handler {

	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			PKWY_MUX_REST_NS,
			'/webhook',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'receive' ),
					'permission_callback' => '__return_true',
				),
				array(
					// Browser-friendly diagnostic so you can verify the route
					// exists by visiting the URL. Mux POSTs to it; humans GET it.
					'methods'             => 'GET',
					'callback'            => array( $this, 'describe' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	// Public, so it says only that the route exists. The secret's state and the
	// event log are on the Diagnostics tab.
	public function describe() {
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'route'  => '/' . PKWY_MUX_REST_NS . '/webhook',
				'method' => 'POST',
				'plugin' => 'pkwy-mux',
				'note'   => 'POST a Mux webhook payload here with a valid Mux-Signature header.',
			),
			200
		);
	}

	public function receive( WP_REST_Request $req ) {

		$settings = Plugin::settings();
		$secret   = isset( $settings['webhook_secret'] ) ? $settings['webhook_secret'] : '';
		$sig      = $req->get_header( 'mux_signature' );
		if ( ! $sig ) {
			$sig = $req->get_header( 'Mux-Signature' );
		}

		$body_raw = $req->get_body();
		if ( ! Mux_Client::verify_webhook( (string) $body_raw, (string) $sig, (string) $secret ) ) {
			self::log_rejection();
			return new WP_Error( 'pkwy_mux_bad_signature', __( 'Invalid signature.', 'pkwy-mux' ), array( 'status' => 401 ) );
		}

		$payload = json_decode( $body_raw, true );
		if ( ! is_array( $payload ) || empty( $payload['type'] ) ) {
			self::log_event( '(malformed)', 0, 'ignored' );
			return new WP_REST_Response( array( 'ok' => true, 'note' => 'ignored' ), 200 );
		}

		$type = (string) $payload['type'];
		$data = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : array();

		// Mux delivers webhooks at-least-once: timeouts on our side, retries on
		// theirs, and intermittent network blips can all surface the same event
		// twice (or more). The payload's top-level `id` is the event's own ID,
		// distinct from the asset / upload IDs in `data`. We keep the last 200
		// in a ring buffer in wp_options and short-circuit on a hit so a stuck
		// retry doesn't re-flip status fields or trigger spurious side effects
		// (filename overwrites, status flapping, double captions request, etc).
		$event_id = isset( $payload['id'] ) ? sanitize_text_field( (string) $payload['id'] ) : '';
		if ( '' !== $event_id && self::is_duplicate_event( $event_id ) ) {
			self::log_event( $type . ' (dup)', 0, 'duplicate' );
			return new WP_REST_Response( array( 'ok' => true, 'note' => 'duplicate' ), 200 );
		}
		if ( '' !== $event_id ) {
			self::record_event_id( $event_id );
		}

		// Capture the Mux environment.id from the first webhook we receive
		// (it's not exposed via the asset API). We use it to build dashboard
		// deep-links so editors can jump from the WP admin to Mux's UI.
		if ( isset( $payload['environment']['id'] ) ) {
			$env_id = sanitize_text_field( $payload['environment']['id'] );
			if ( '' !== $env_id ) {
				$opt = get_option( PKWY_MUX_OPT_KEY );
				if ( ! is_array( $opt ) ) { $opt = array(); }
				if ( ! isset( $opt['mux_env_id'] ) || $opt['mux_env_id'] !== $env_id ) {
					$opt['mux_env_id'] = $env_id;
					$opt['mux_env_name'] = isset( $payload['environment']['name'] ) ? sanitize_text_field( $payload['environment']['name'] ) : '';
					update_option( PKWY_MUX_OPT_KEY, $opt );
				}
			}
		}

		$post_id = $this->resolve_post_id( $type, $data );
		self::log_event( $type, $post_id, $post_id > 0 ? 'routed' : 'unrouted' );
		if ( $post_id <= 0 ) {
			// Event we can't route — accept it so MUX doesn't retry.
			return new WP_REST_Response( array( 'ok' => true, 'note' => 'unrouted' ), 200 );
		}

		switch ( $type ) {
			case 'video.upload.asset_created':
				$asset_id = isset( $data['asset_id'] ) ? sanitize_text_field( $data['asset_id'] ) : '';
				if ( '' !== $asset_id ) {
					update_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, $asset_id );
					update_post_meta( $post_id, PKWY_MUX_META_STATUS, 'asset_created' );
				}
				break;

			case 'video.upload.errored':
			case 'video.upload.cancelled':
				$err = isset( $data['error']['message'] ) ? wp_strip_all_tags( $data['error']['message'] ) : 'upload error';
				self::mark_errored( $post_id, $err, $data );
				break;

			case 'video.asset.created':
				update_post_meta( $post_id, PKWY_MUX_META_STATUS, 'preparing' );
				break;

			case 'video.asset.ready':
				self::apply_asset_ready( $post_id, $data );
				break;

			case 'video.asset.errored':
				$err = isset( $data['errors'][0]['messages'][0] ) ? wp_strip_all_tags( $data['errors'][0]['messages'][0] ) : 'asset error';
				self::mark_errored( $post_id, $err, $data );
				break;

			case 'video.asset.deleted':
				// WordPress clears the asset ID when it does the deleting, so an
				// ID still here means the asset went away at Mux.
				$asset_id = isset( $data['id'] ) ? sanitize_text_field( $data['id'] ) : '';
				$is_news  = '' !== $asset_id
					&& $asset_id === (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true )
					&& 'asset deleted' !== (string) get_post_meta( $post_id, PKWY_MUX_META_ERROR, true );
				update_post_meta( $post_id, PKWY_MUX_META_STATUS, 'errored' );
				update_post_meta( $post_id, PKWY_MUX_META_ERROR, 'asset deleted' );
				if ( $is_news ) {
					do_action( 'pkwy_mux_stream_deleted', $post_id, $asset_id, 'mux' );
				}
				break;

			// Captions / track lifecycle. Mux fires `created` when a track
			// is queued, `ready` when it's playable, `errored` if generation
			// failed, `deleted` when removed. We re-pull the asset on each
			// of these so our cached tracks[] meta stays current — that's
			// what the editor view watches to flip the "Captions: Available"
			// badge live.
			case 'video.asset.track.created':
			case 'video.asset.track.ready':
			case 'video.asset.track.errored':
			case 'video.asset.track.deleted':
				self::refresh_asset_into_post( $post_id );
				break;

			// Static renditions lifecycle. Mux fires `preparing` while the
			// MP4s are being generated and `ready` when downloadable. We
			// mirror the status onto postmeta and re-pull tracks/quality
			// while we're at it so the editor view's pill flips without a
			// manual refresh.
			case 'video.asset.static_renditions.preparing':
				update_post_meta( $post_id, PKWY_MUX_META_STATIC_RENDS, 'preparing' );
				break;

			case 'video.asset.static_renditions.ready':
				update_post_meta( $post_id, PKWY_MUX_META_STATIC_RENDS, 'ready' );
				self::refresh_asset_into_post( $post_id );
				break;

			case 'video.asset.static_renditions.deleted':
				update_post_meta( $post_id, PKWY_MUX_META_STATIC_RENDS, '' );
				delete_post_meta( $post_id, PKWY_MUX_META_ALLOW_DOWNLOAD );
				break;

			case 'video.asset.static_renditions.errored':
				update_post_meta( $post_id, PKWY_MUX_META_STATIC_RENDS, 'errored' );
				break;

			// Asset-level updated event — fires on most asset mutations.
			// Cheap to keep our cache fresh.
			case 'video.asset.updated':
				if ( ! empty( $data ) && isset( $data['id'] ) ) {
					self::apply_asset_ready( $post_id, $data );
				}
				break;

			default:
				// Unhandled type — accept silently.
				break;
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Re-pull the full Mux asset object and apply its full state to the
	 * Stream post. Used by track / static-rendition lifecycle events whose
	 * webhook payloads don't carry the up-to-date tracks[] array — only
	 * Mux's API does.
	 *
	 * Best-effort: silently no-ops if the asset_id is missing or the
	 * client isn't configured. The 5-minute cron also does this, so we'll
	 * eventually catch up either way.
	 */
	public static function refresh_asset_into_post( $post_id ) {
		$post_id  = (int) $post_id;
		$asset_id = (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true );
		if ( '' === $asset_id ) {
			return;
		}
		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			return;
		}
		$asset = $client->get_asset( $asset_id );
		if ( is_wp_error( $asset ) || empty( $asset['id'] ) ) {
			return;
		}
		self::apply_asset_ready( $post_id, $asset );
	}

	/**
	 * Apply the data from a `video.asset.ready` event (or an API
	 * Asset GET) to a Stream post.
	 */
	public static function apply_asset_ready( $post_id, array $data ) {
		$post_id = (int) $post_id;

		// Asset ID may not yet be on the post if we missed the upload.asset_created event.
		if ( isset( $data['id'] ) ) {
			update_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, sanitize_text_field( $data['id'] ) );
		}

		// Public playback ID.
		if ( isset( $data['playback_ids'] ) && is_array( $data['playback_ids'] ) ) {
			foreach ( $data['playback_ids'] as $pb ) {
				if ( isset( $pb['policy'], $pb['id'] ) && 'public' === $pb['policy'] ) {
					update_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, sanitize_text_field( $pb['id'] ) );
					break;
				}
			}
		}

		if ( isset( $data['duration'] ) ) {
			update_post_meta( $post_id, PKWY_MUX_META_DURATION, (float) $data['duration'] );
		}

		if ( isset( $data['aspect_ratio'] ) ) {
			update_post_meta( $post_id, PKWY_MUX_META_ASPECT_RATIO, sanitize_text_field( $data['aspect_ratio'] ) );
		}

		// Quality tier (basic / plus / premium) — this is what determines
		// per-minute storage and delivery pricing in Mux's billing.
		if ( isset( $data['video_quality'] ) && '' !== (string) $data['video_quality'] ) {
			update_post_meta( $post_id, PKWY_MUX_META_VIDEO_QUALITY, sanitize_text_field( $data['video_quality'] ) );
		}

		// Asset creation timestamp (Mux returns Unix seconds as a string in
		// most payloads — coerce to int for storage). Used by the editor view
		// to show "Created N days ago" alongside the quality tier.
		if ( isset( $data['created_at'] ) && '' !== (string) $data['created_at'] ) {
			$created = is_numeric( $data['created_at'] ) ? (int) $data['created_at'] : strtotime( (string) $data['created_at'] );
			if ( $created > 0 ) {
				update_post_meta( $post_id, PKWY_MUX_META_CREATED_AT, $created );
			}
		}

		// Authoritative media_type. We check multiple signals — Mux's
		// `max_stored_resolution` casing varies ("audio-only" / "Audio only"
		// have both been observed). The track list is more reliable: an
		// audio-only asset has audio tracks but no video track.
		if ( isset( $data['max_stored_resolution'] ) ) {
			update_post_meta( $post_id, PKWY_MUX_META_MAX_RESOLUTION, sanitize_text_field( $data['max_stored_resolution'] ) );
		}
		$media_type = self::derive_media_type( $data );
		if ( '' !== $media_type ) {
			update_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, $media_type );
		}

		// Full tracks[] array — used by the editor view to surface "captions
		// available?" without re-querying Mux, and by the public render layer
		// to enable the CC button on <mux-player>. We trim each track to a
		// safe whitelist before storing (Mux occasionally adds new fields).
		if ( isset( $data['tracks'] ) && is_array( $data['tracks'] ) ) {
			$tracks = array();
			foreach ( $data['tracks'] as $tr ) {
				if ( ! is_array( $tr ) ) { continue; }
				$tracks[] = array(
					'id'              => isset( $tr['id'] ) ? (string) $tr['id'] : '',
					'type'            => isset( $tr['type'] ) ? (string) $tr['type'] : '',
					'duration'        => isset( $tr['duration'] ) ? (float) $tr['duration'] : 0.0,
					'max_width'       => isset( $tr['max_width'] ) ? (int) $tr['max_width'] : 0,
					'max_height'      => isset( $tr['max_height'] ) ? (int) $tr['max_height'] : 0,
					'language_code'   => isset( $tr['language_code'] ) ? (string) $tr['language_code'] : '',
					'name'            => isset( $tr['name'] ) ? (string) $tr['name'] : '',
					'text_source'     => isset( $tr['text_source'] ) ? (string) $tr['text_source'] : '',
					'text_type'       => isset( $tr['text_type'] ) ? (string) $tr['text_type'] : '',
					'closed_captions' => ! empty( $tr['closed_captions'] ),
					'status'          => isset( $tr['status'] ) ? (string) $tr['status'] : '',
				);
			}
			update_post_meta( $post_id, PKWY_MUX_META_TRACKS, wp_json_encode( $tracks ) );
		}

		// MP4 download status. `mp4_support` is what we requested; the
		// rendition pipeline emits `static_renditions.status` when it's done.
		if ( isset( $data['mp4_support'] ) ) {
			update_post_meta( $post_id, PKWY_MUX_META_MP4_SUPPORT, sanitize_text_field( (string) $data['mp4_support'] ) );
		}
		if ( isset( $data['static_renditions']['status'] ) ) {
			update_post_meta( $post_id, PKWY_MUX_META_STATIC_RENDS, sanitize_text_field( (string) $data['static_renditions']['status'] ) );
		}

		// Mux also sends updates while it is still encoding. Those carry details
		// worth keeping, but the stream is not ready yet.
		if ( isset( $data['status'] ) && 'ready' !== $data['status'] ) {
			return;
		}
		delete_post_meta( $post_id, PKWY_MUX_META_ERROR );
		if ( self::change_status( $post_id, 'ready' ) ) {
			do_action( 'pkwy_mux_stream_ready', $post_id, $data );
		}
	}

	/** Record a failure and announce it once. */
	public static function mark_errored( $post_id, $message, array $data = array() ) {
		update_post_meta( $post_id, PKWY_MUX_META_ERROR, $message );
		if ( self::change_status( $post_id, 'errored' ) ) {
			do_action( 'pkwy_mux_stream_errored', (int) $post_id, $message, $data );
		}
	}

	/**
	 * Set the status. True only for the one request that changed it: a webhook
	 * and a sync can report the same thing at the same moment, so the write
	 * names the value it replaces and a loser looks again.
	 */
	private static function change_status( $post_id, $new ) {
		for ( $i = 0; $i < 3; $i++ ) {
			wp_cache_delete( $post_id, 'post_meta' );
			$old = (string) get_post_meta( $post_id, PKWY_MUX_META_STATUS, true );
			if ( $new === $old ) {
				return false;
			}
			if ( update_post_meta( $post_id, PKWY_MUX_META_STATUS, $new, $old ) ) {
				return true;
			}
		}
		update_post_meta( $post_id, PKWY_MUX_META_STATUS, $new );
		return false;
	}

	/**
	 * Returns 'audio' or 'video' from a Mux Asset payload, using the most
	 * reliable signal available.
	 *
	 *   1. tracks[] — if any track has type=video, the asset is video. If
	 *      tracks exist with no video among them, it's audio. (Most reliable.)
	 *   2. max_stored_resolution — lenient string match. Mux has shipped this
	 *      as "audio-only", "Audio only", and "Audio-only" in different
	 *      payloads; we lowercase + collapse non-letters before comparing.
	 *
	 * Returns '' if neither signal is present (caller should leave existing
	 * postmeta alone).
	 */
	public static function derive_media_type( array $data ) {

		if ( isset( $data['tracks'] ) && is_array( $data['tracks'] ) && ! empty( $data['tracks'] ) ) {
			$has_video_track = false;
			foreach ( $data['tracks'] as $tr ) {
				if ( is_array( $tr ) && isset( $tr['type'] ) && 'video' === strtolower( (string) $tr['type'] ) ) {
					$has_video_track = true;
					break;
				}
			}
			return $has_video_track ? 'video' : 'audio';
		}

		if ( isset( $data['max_stored_resolution'] ) ) {
			$normalized = preg_replace( '/[^a-z]/', '', strtolower( (string) $data['max_stored_resolution'] ) );
			if ( false !== strpos( (string) $normalized, 'audioonly' ) ) {
				return 'audio';
			}
			if ( '' !== (string) $normalized ) {
				return 'video';
			}
		}

		return '';
	}

	/**
	 * The Stream post an event is about, or 0. Only the upload ID or asset ID
	 * decides. The post number in `passthrough` is not proof: a staging copy on
	 * the same Mux account has posts with the same numbers, and its events reach
	 * this site too. It only picks between streams that hold the same video.
	 */
	private function resolve_post_id( $type, array $data ) {
		$id        = isset( $data['id'] ) ? sanitize_text_field( $data['id'] ) : '';
		$upload_id = isset( $data['upload_id'] ) ? sanitize_text_field( $data['upload_id'] ) : '';
		$asset_id  = isset( $data['asset_id'] ) ? sanitize_text_field( $data['asset_id'] ) : '';
		if ( '' === $upload_id && 0 === strpos( $type, 'video.upload.' ) ) {
			$upload_id = $id;
		}
		// Track events carry the track's own ID in `id` and the asset's in `asset_id`.
		if ( '' === $asset_id && 0 === strpos( $type, 'video.asset.' ) ) {
			$asset_id = $id;
		}

		$passthrough = '';
		if ( isset( $data['passthrough'] ) ) {
			$passthrough = (string) $data['passthrough'];
		} elseif ( isset( $data['new_asset_settings']['passthrough'] ) ) {
			$passthrough = (string) $data['new_asset_settings']['passthrough'];
		}
		if ( '' !== $passthrough && ctype_digit( $passthrough ) ) {
			$pid = (int) $passthrough;
			if ( PKWY_MUX_CPT_STREAM === get_post_type( $pid ) && (
				( '' !== $upload_id && $upload_id === (string) get_post_meta( $pid, PKWY_MUX_META_UPLOAD_ID, true ) )
				|| ( '' !== $asset_id && $asset_id === (string) get_post_meta( $pid, PKWY_MUX_META_ASSET_ID, true ) )
			) ) {
				return $pid;
			}
		}

		$pid = self::find_post_by_meta( PKWY_MUX_META_UPLOAD_ID, $upload_id );
		return $pid > 0 ? $pid : self::find_post_by_meta( PKWY_MUX_META_ASSET_ID, $asset_id );
	}

	// -------------------------------------------------------------------------
	// Recent-events ring buffer (for the Diagnostics tab).
	// -------------------------------------------------------------------------

	const LOG_OPTION       = 'pkwy_mux_webhook_log';
	const LOG_MAX          = 25;
	const SEEN_IDS_OPTION  = 'pkwy_mux_seen_event_ids';
	const SEEN_IDS_MAX     = 200;

	/**
	 * Returns true if we've already processed this Mux event ID.
	 */
	public static function is_duplicate_event( $event_id ) {
		$seen = get_option( self::SEEN_IDS_OPTION );
		if ( ! is_array( $seen ) ) { return false; }
		return in_array( (string) $event_id, $seen, true );
	}

	/**
	 * Push an event ID onto the seen-IDs ring buffer (newest first).
	 */
	public static function record_event_id( $event_id ) {
		$seen = get_option( self::SEEN_IDS_OPTION );
		if ( ! is_array( $seen ) ) { $seen = array(); }
		array_unshift( $seen, (string) $event_id );
		if ( count( $seen ) > self::SEEN_IDS_MAX ) {
			$seen = array_slice( $seen, 0, self::SEEN_IDS_MAX );
		}
		// `autoload = false` so we don't pay the cost on every WP page load.
		update_option( self::SEEN_IDS_OPTION, $seen, false );
	}

	public static function log_event( $type, $post_id, $note ) {
		$log = get_option( self::LOG_OPTION );
		if ( ! is_array( $log ) ) { $log = array(); }
		array_unshift( $log, array(
			'ts'      => time(),
			'type'    => (string) $type,
			'post_id' => (int) $post_id,
			'note'    => (string) $note,
		) );
		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, 0, self::LOG_MAX );
		}
		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * Record a refused request. Anyone can cause one, so refusals share a
	 * single row and are written at most once every five minutes: junk can
	 * neither load the database nor push real events out of the log.
	 */
	private static function log_rejection() {
		if ( get_transient( 'pkwy_mux_rejection_logged' ) ) {
			return;
		}
		set_transient( 'pkwy_mux_rejection_logged', 1, 300 );
		$log = array_values( array_filter( self::get_log(), function ( $row ) {
			return ! isset( $row['note'] ) || 'bad_signature' !== $row['note'];
		} ) );
		array_unshift( $log, array(
			'ts'      => time(),
			'type'    => '(rejected)',
			'post_id' => 0,
			'note'    => 'bad_signature',
		) );
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	public static function get_log() {
		$log = get_option( self::LOG_OPTION );
		return is_array( $log ) ? $log : array();
	}

	public static function clear_log() {
		delete_option( self::LOG_OPTION );
	}

	public static function find_post_by_meta( $key, $value ) {
		if ( '' === (string) $value ) { return 0; }
		$q = new \WP_Query( array(
			'post_type'      => PKWY_MUX_CPT_STREAM,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => $key,
					'value'   => $value,
					'compare' => '=',
				),
			),
		) );
		return ! empty( $q->posts ) ? (int) $q->posts[0] : 0;
	}
}
