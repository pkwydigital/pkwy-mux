<?php
/**
 * Local cost estimation against Mux's published price list.
 *
 * Mux doesn't expose a "current bill" via API — the Billing Breakdown lives in
 * their dashboard. This estimator calculates a *local* approximation from the
 * stream metadata we already have (duration + max_resolution + media_type),
 * applied against the published rates for the selected video quality tier.
 *
 * Pricing source: https://www.mux.com/docs/pricing/video.md (per-minute rates,
 * basic + plus + premium tiers, first volume tier — most sites stay under 5K
 * input min / 50K stored min / 500K delivery min per month).
 *
 * Last verified against Mux's published rates: 2026-05-01.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cost_Estimator {

	/**
	 * Per-minute storage rates ($USD), first 50,000-min/month tier.
	 * Matches Mux's published price list for basic/plus quality.
	 */
	const STORAGE_RATES = array(
		'basic' => array(
			'audio-only' => 0.000240,
			'720p'       => 0.002400,
			'1080p'      => 0.003000,
			'1440p'      => 0.004800,
			'2160p'      => 0.009600,
		),
		'plus' => array(
			'audio-only' => 0.000240,
			'720p'       => 0.002400,
			'1080p'      => 0.003000,
			'1440p'      => 0.004800,
			'2160p'      => 0.009600,
		),
		'premium' => array(
			'audio-only' => 0.000240,
			'720p'       => 0.003600,
			'1080p'      => 0.004500,
			'1440p'      => 0.007200,
			'2160p'      => 0.014400,
		),
	);

	/**
	 * Per-minute delivery rates ($USD), first 500K-min/month tier
	 * (after the free 100K minutes).
	 */
	const DELIVERY_RATES = array(
		'basic' => array(
			'audio-only' => 0.000080,
			'720p'       => 0.000800,
			'1080p'      => 0.001000,
			'1440p'      => 0.001600,
			'2160p'      => 0.003200,
		),
		'plus' => array(
			'audio-only' => 0.000080,
			'720p'       => 0.000800,
			'1080p'      => 0.001000,
			'1440p'      => 0.001600,
			'2160p'      => 0.003200,
		),
		'premium' => array(
			'audio-only' => 0.000080,
			'720p'       => 0.001200,
			'1080p'      => 0.001500,
			'1440p'      => 0.002400,
			'2160p'      => 0.004800,
		),
	);

	/**
	 * Per-minute encoding/input rates ($USD), basic is FREE for all resolutions.
	 * Plus + premium have charges shown for context.
	 */
	const INPUT_RATES = array(
		'basic'   => array( 'audio-only' => 0, '720p' => 0, '1080p' => 0, '1440p' => 0, '2160p' => 0 ),
		'plus'    => array( 'audio-only' => 0.002500, '720p' => 0.025000, '1080p' => 0.031250, '1440p' => 0.050000, '2160p' => 0.100000 ),
		'premium' => array( 'audio-only' => 0.002500, '720p' => 0.037500, '1080p' => 0.046875, '1440p' => 0.075000, '2160p' => 0.150000 ),
	);

	const FREE_DELIVERY_MINUTES_PER_MONTH = 100000;

	/**
	 * Walk every Stream post and return an estimate.
	 *
	 * @param string $quality 'basic' | 'plus' | 'premium' — assumed quality tier.
	 *                         Defaults to 'basic' (Mux's default).
	 * @return array
	 */
	public static function estimate( $quality = 'basic' ) {
		if ( ! isset( self::STORAGE_RATES[ $quality ] ) ) {
			$quality = 'basic';
		}

		$buckets = array(
			'audio-only' => array( 'minutes' => 0, 'count' => 0 ),
			'720p'       => array( 'minutes' => 0, 'count' => 0 ),
			'1080p'      => array( 'minutes' => 0, 'count' => 0 ),
			'1440p'      => array( 'minutes' => 0, 'count' => 0 ),
			'2160p'      => array( 'minutes' => 0, 'count' => 0 ),
			'unknown'    => array( 'minutes' => 0, 'count' => 0 ),
		);
		$total_minutes = 0.0;
		$total_count   = 0;

		$ids = get_posts(
			array(
				'post_type'      => PKWY_MUX_CPT_STREAM,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $ids as $id ) {
			$dur     = (float) get_post_meta( $id, PKWY_MUX_META_DURATION, true );
			$mtype   = (string) get_post_meta( $id, PKWY_MUX_META_MEDIA_TYPE, true );
			$max_res = (string) get_post_meta( $id, PKWY_MUX_META_MAX_RESOLUTION, true );
			$status  = (string) get_post_meta( $id, PKWY_MUX_META_STATUS, true );

			// Only count streams that are actually stored on Mux.
			if ( 'ready' !== $status ) {
				continue;
			}
			if ( $dur <= 0 ) {
				continue;
			}

			$minutes = $dur / 60.0;
			$bucket  = self::resolve_bucket( $mtype, $max_res );

			$buckets[ $bucket ]['minutes'] += $minutes;
			$buckets[ $bucket ]['count']   += 1;
			$total_minutes                 += $minutes;
			$total_count                   += 1;
		}

		// Storage cost (per month).
		$monthly_storage = 0.0;
		foreach ( $buckets as $key => $b ) {
			if ( 'unknown' === $key ) { continue; }
			$rate              = self::STORAGE_RATES[ $quality ][ $key ];
			$monthly_storage  += $b['minutes'] * $rate;
		}

		// Delivery cost — we can't measure actual delivery without Mux Data API.
		// Show a reference table + the free tier note. No estimate here.

		return array(
			'quality'         => $quality,
			'buckets'         => $buckets,
			'total_minutes'   => $total_minutes,
			'total_count'     => $total_count,
			'monthly_storage' => $monthly_storage,
			'annual_storage'  => $monthly_storage * 12,
			'storage_rates'   => self::STORAGE_RATES[ $quality ],
			'delivery_rates'  => self::DELIVERY_RATES[ $quality ],
			'input_rates'     => self::INPUT_RATES[ $quality ],
			'last_verified'   => '2026-05-01',
		);
	}

	private static function resolve_bucket( $media_type, $max_res ) {
		if ( 'audio' === $media_type || 'audio-only' === strtolower( $max_res ) ) {
			return 'audio-only';
		}
		// Normalize resolution string.
		$res = strtolower( trim( $max_res ) );
		if ( in_array( $res, array( '720p', '1080p', '1440p', '2160p' ), true ) ) {
			return $res;
		}
		// Coarser fallbacks Mux sometimes returns.
		if ( in_array( $res, array( '270p', '360p', '480p', '540p' ), true ) ) {
			return '720p'; // billed at the up-to-720p rate
		}
		return 'unknown';
	}
}
