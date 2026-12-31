<?php
/**
 * 5-minute cron poll fallback. If the webhook misses an event (network blip,
 * misconfigured signing secret, etc.) this catches up with the MUX API and
 * reconciles the Stream's metadata.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Asset_Sync {

	public function hooks() {
		add_action( PKWY_MUX_CRON_SYNC, array( __CLASS__, 'run' ) );
	}

	/**
	 * Sync every Stream that's stuck in a non-terminal state for >2 minutes.
	 */
	public static function run() {
		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			return;
		}

		$ids = self::find_pending_streams();
		foreach ( $ids as $post_id ) {
			self::sync_one( (int) $post_id, $client );
		}
	}

	/**
	 * Sync a single Stream. Returns true on success, false on no-op.
	 */
	public static function sync_one( $post_id, $client = null ) {
		$post_id = (int) $post_id;
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			return false;
		}
		if ( null === $client ) {
			$client = new Mux_Client();
		}
		if ( ! $client->is_configured() ) {
			return false;
		}

		$asset_id  = (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true );
		$upload_id = (string) get_post_meta( $post_id, PKWY_MUX_META_UPLOAD_ID, true );

		// If we don't have an asset_id yet, look up the upload to see if it
		// has been resolved into one.
		if ( '' === $asset_id && '' !== $upload_id ) {
			$upload = $client->get_upload( $upload_id );
			if ( is_wp_error( $upload ) ) {
				return false;
			}
			if ( isset( $upload['asset_id'] ) && '' !== (string) $upload['asset_id'] ) {
				$asset_id = sanitize_text_field( $upload['asset_id'] );
				update_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, $asset_id );
				update_post_meta( $post_id, PKWY_MUX_META_STATUS, 'asset_created' );
			} elseif ( isset( $upload['status'] ) && 'errored' === $upload['status'] ) {
				Webhook_Handler::mark_errored( $post_id, 'upload errored', $upload );
				return true;
			} else {
				return false;
			}
		}

		if ( '' === $asset_id ) {
			return false;
		}

		$asset = $client->get_asset( $asset_id );
		if ( is_wp_error( $asset ) ) {
			return false;
		}

		$status = isset( $asset['status'] ) ? (string) $asset['status'] : '';
		if ( 'ready' === $status ) {
			Webhook_Handler::apply_asset_ready( $post_id, $asset );
			return true;
		}
		if ( 'errored' === $status ) {
			$err = isset( $asset['errors'][0]['messages'][0] ) ? wp_strip_all_tags( $asset['errors'][0]['messages'][0] ) : 'asset error';
			Webhook_Handler::mark_errored( $post_id, $err, $asset );
			return true;
		}

		// Still preparing — just refresh the status pill.
		update_post_meta( $post_id, PKWY_MUX_META_STATUS, 'preparing' );
		return false;
	}

	private static function find_pending_streams() {
		$args = array(
			'post_type'      => PKWY_MUX_CPT_STREAM,
			'post_status'    => 'any',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// Retry guard: only reconcile streams edited in the last 7 days.
			// Without this, a stream stuck in a non-terminal state (lost
			// webhook AND asset gone at Mux, revoked credentials, …) would be
			// re-polled against the Mux API every 5 minutes forever — errors
			// don't advance the status. Mux encodes in minutes, so anything
			// still pending after 7 untouched days needs a human anyway;
			// re-saving the Stream post puts it back in the window.
			'date_query'     => array(
				array(
					'column' => 'post_modified_gmt',
					'after'  => '7 days ago',
				),
			),
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => PKWY_MUX_META_STATUS,
					'value'   => array( 'waiting', 'asset_created', 'preparing' ),
					'compare' => 'IN',
				),
			),
		);
		$filtered = apply_filters( 'pkwy_mux_sync_query_args', $args );
		$args     = is_array( $filtered ) ? $filtered : $args;
		// The caller needs stream IDs, whatever else changed.
		$args['post_type'] = PKWY_MUX_CPT_STREAM;
		$args['fields']    = 'ids';

		$q = new \WP_Query( $args );
		return ! empty( $q->posts ) ? $q->posts : array();
	}
}
