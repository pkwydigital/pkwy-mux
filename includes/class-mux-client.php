<?php
/**
 * Thin HTTP wrapper around the MUX REST API.
 *
 * We use wp_remote_request() instead of the official mux/mux-php Composer
 * package because: (1) Composer in WordPress plugins is a maintenance burden,
 * (2) the surface area we need is small (Direct Uploads create + Asset get +
 * webhook signature), (3) wp_remote_* gives us WP's HTTP retries / TLS handling
 * for free.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mux_Client {

	const API_BASE = 'https://api.mux.com';

	private $token_id;
	private $token_secret;

	/** @var \MuxPhp\Configuration|null */
	private $sdk_config = null;

	public function __construct( $token_id = '', $token_secret = '' ) {
		if ( '' === $token_id || '' === $token_secret ) {
			$settings           = Plugin::settings();
			$token_id           = isset( $settings['mux_token_id'] )     ? $settings['mux_token_id']     : '';
			$token_secret_raw   = isset( $settings['mux_token_secret'] ) ? $settings['mux_token_secret'] : '';
			$token_secret       = self::decrypt( $token_secret_raw );
		}
		$this->token_id     = (string) $token_id;
		$this->token_secret = (string) $token_secret;
	}

	public function is_configured() {
		return '' !== $this->token_id && '' !== $this->token_secret;
	}

	/**
	 * True when the official mux/mux-php SDK is loaded *and* we have valid
	 * credentials. Methods below check this gate and delegate to the SDK
	 * when on, falling back to the hand-rolled wp_remote_request path when
	 * off. Either path produces the same return shape (decoded array on
	 * success, WP_Error on failure) so callers don't need to care.
	 */
	public function sdk_available() {
		return defined( 'PKWY_MUX_SDK_AVAILABLE' ) && PKWY_MUX_SDK_AVAILABLE && $this->is_configured();
	}

	/**
	 * Lazily build a MuxPhp\Configuration with our credentials. Cached on
	 * the instance so we don't rebuild it for every call.
	 *
	 * @return \MuxPhp\Configuration|null Null when SDK isn't loaded.
	 */
	private function sdk_config() {
		if ( ! $this->sdk_available() ) {
			return null;
		}
		if ( null !== $this->sdk_config ) {
			return $this->sdk_config;
		}
		$config = \MuxPhp\Configuration::getDefaultConfiguration();
		$config->setUsername( $this->token_id );
		$config->setPassword( $this->token_secret );
		$this->sdk_config = $config;
		return $this->sdk_config;
	}

	/**
	 * Convert a MuxPhp\ApiException into a WP_Error matching the shape the
	 * rest of the plugin expects (status + body fields on $data).
	 */
	private function sdk_error_to_wp( $exception ) {
		$status = method_exists( $exception, 'getCode' ) ? (int) $exception->getCode() : 0;
		$body   = null;
		if ( method_exists( $exception, 'getResponseBody' ) ) {
			$raw  = $exception->getResponseBody();
			$body = is_string( $raw ) ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		}
		$message = method_exists( $exception, 'getMessage' ) ? $exception->getMessage() : 'Mux SDK error';
		if ( is_array( $body ) && isset( $body['error']['messages'][0] ) ) {
			$message = (string) $body['error']['messages'][0];
		}
		return new WP_Error( 'pkwy_mux_api', $message, array( 'status' => $status, 'body' => $body ) );
	}

	/**
	 * Coerce an SDK model object into a plain associative array, matching
	 * the shape callers already expect from json_decode'd API responses.
	 * The SDK's models implement JsonSerializable, so json_encode->decode
	 * is the cleanest way to flatten — and stays correct as Mux adds
	 * fields without us having to map them by hand.
	 */
	private function sdk_object_to_array( $object ) {
		if ( null === $object ) {
			return array();
		}
		$json = wp_json_encode( $object );
		if ( false === $json ) {
			return array();
		}
		$arr = json_decode( $json, true );
		return is_array( $arr ) ? $arr : array();
	}

	/**
	 * Perform an authenticated request against the MUX API.
	 *
	 * @return array|WP_Error decoded JSON on success, WP_Error on failure.
	 */
	public function request( $method, $path, $body = null ) {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'pkwy_mux_no_credentials', __( 'MUX credentials are not configured.', 'pkwy-mux' ) );
		}

		$url  = self::API_BASE . $path;
		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $this->token_id . ':' . $this->token_secret ),
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$resp = wp_remote_request( $url, $args );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$code    = wp_remote_retrieve_response_code( $resp );
		$payload = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( $code >= 400 ) {
			$msg = isset( $payload['error']['messages'][0] )
				? $payload['error']['messages'][0]
				: sprintf( 'MUX API HTTP %d', $code );
			return new WP_Error( 'pkwy_mux_api', $msg, array( 'status' => $code, 'body' => $payload ) );
		}

		return is_array( $payload ) ? $payload : array();
	}

	// -------------------------------------------------------------------------
	// Direct Uploads.
	// -------------------------------------------------------------------------

	public function create_direct_upload( $cors_origin, $playback_policy = 'public', $passthrough = '', $video_quality = '' ) {

		// SDK path — delegates to MuxPhp\Api\DirectUploadsApi.
		if ( $this->sdk_available() ) {
			try {
				$asset_settings = new \MuxPhp\Models\CreateAssetRequest( array(
					'playback_policy' => array( $playback_policy ),
				) );
				if ( '' !== $passthrough ) {
					$asset_settings->setPassthrough( (string) $passthrough );
				}
				if ( in_array( $video_quality, array( 'basic', 'plus', 'premium' ), true ) ) {
					$asset_settings->setVideoQuality( $video_quality );
				}
				$req = new \MuxPhp\Models\CreateUploadRequest( array(
					'cors_origin'        => (string) $cors_origin,
					'new_asset_settings' => $asset_settings,
				) );
				$api  = new \MuxPhp\Api\DirectUploadsApi( null, $this->sdk_config() );
				$resp = $api->createDirectUpload( $req );
				return $this->sdk_object_to_array( $resp->getData() );
			} catch ( \Throwable $e ) {
				return $this->sdk_error_to_wp( $e );
			}
		}

		// Hand-rolled fallback.
		$body = array(
			'cors_origin'         => $cors_origin,
			'new_asset_settings'  => array(
				'playback_policy' => array( $playback_policy ),
			),
		);
		if ( '' !== $passthrough ) {
			$body['new_asset_settings']['passthrough'] = $passthrough;
		}
		// `video_quality` is a per-asset Mux setting that controls which
		// pricing tier the asset lives in (basic / plus / premium). Only send
		// it when explicitly requested — sending an empty string would let
		// Mux default to "plus" on some accounts (their dashboard default).
		if ( in_array( $video_quality, array( 'basic', 'plus', 'premium' ), true ) ) {
			$body['new_asset_settings']['video_quality'] = $video_quality;
		}
		$resp = $this->request( 'POST', '/video/v1/uploads', $body );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		return isset( $resp['data'] ) ? $resp['data'] : array();
	}

	public function get_upload( $upload_id ) {
		if ( $this->sdk_available() ) {
			try {
				$api  = new \MuxPhp\Api\DirectUploadsApi( null, $this->sdk_config() );
				$resp = $api->getDirectUpload( $upload_id );
				return $this->sdk_object_to_array( $resp->getData() );
			} catch ( \Throwable $e ) {
				return $this->sdk_error_to_wp( $e );
			}
		}
		$resp = $this->request( 'GET', '/video/v1/uploads/' . rawurlencode( $upload_id ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		return isset( $resp['data'] ) ? $resp['data'] : array();
	}

	// -------------------------------------------------------------------------
	// Assets.
	// -------------------------------------------------------------------------

	public function get_asset( $asset_id ) {
		if ( $this->sdk_available() ) {
			try {
				$api  = new \MuxPhp\Api\AssetsApi( null, $this->sdk_config() );
				$resp = $api->getAsset( $asset_id );
				return $this->sdk_object_to_array( $resp->getData() );
			} catch ( \Throwable $e ) {
				return $this->sdk_error_to_wp( $e );
			}
		}
		$resp = $this->request( 'GET', '/video/v1/assets/' . rawurlencode( $asset_id ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		return isset( $resp['data'] ) ? $resp['data'] : array();
	}

	public function delete_asset( $asset_id ) {
		if ( $this->sdk_available() ) {
			try {
				$api = new \MuxPhp\Api\AssetsApi( null, $this->sdk_config() );
				$api->deleteAsset( $asset_id );
				return array(); // SDK returns void on 204
			} catch ( \Throwable $e ) {
				return $this->sdk_error_to_wp( $e );
			}
		}
		return $this->request( 'DELETE', '/video/v1/assets/' . rawurlencode( $asset_id ) );
	}

	/**
	 * Trigger Mux's auto-captioning workflow. Mux generates captions in the
	 * background (typically 30–60s) and emits `video.asset.track.ready` plus
	 * an updated `video.asset.updated` event when finished.
	 *
	 * Reference: https://docs.mux.com/api-reference/video#operation/create-asset-track
	 */
	public function create_generated_captions_track( $asset_id, $language_code = 'en', $name = 'English (auto-generated)' ) {
		if ( $this->sdk_available() ) {
			try {
				$req = new \MuxPhp\Models\CreateTrackRequest( array(
					'type'            => 'text',
					'text_type'       => 'subtitles',
					'text_source'     => 'generated_vod',
					'language_code'   => (string) $language_code,
					'name'            => (string) $name,
					'closed_captions' => false,
				) );
				$api  = new \MuxPhp\Api\AssetsApi( null, $this->sdk_config() );
				$resp = $api->createAssetTrack( $asset_id, $req );
				return $this->sdk_object_to_array( $resp->getData() );
			} catch ( \Throwable $e ) {
				return $this->sdk_error_to_wp( $e );
			}
		}
		$body = array(
			'type'          => 'text',
			'text_type'     => 'subtitles',
			'text_source'   => 'generated_vod',
			'language_code' => (string) $language_code,
			'name'          => (string) $name,
			'closed_captions' => false,
		);
		$resp = $this->request( 'POST', '/video/v1/assets/' . rawurlencode( $asset_id ) . '/tracks', $body );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		return isset( $resp['data'] ) ? $resp['data'] : array();
	}

	/**
	 * Toggle MP4 static renditions on a Mux asset. Standard renditions are
	 * free; capped-1080p and audio-only-mp4 are also free; the `dvr` and
	 * legacy non-standard tiers are paid. We only expose 'standard' / 'none'.
	 *
	 * Reference: https://docs.mux.com/api-reference/video#operation/update-asset-mp4-support
	 */
	public function set_mp4_support( $asset_id, $mp4_support = 'standard' ) {
		$valid = array( 'none', 'standard', 'capped-1080p', 'audio-only,capped-1080p' );
		if ( ! in_array( $mp4_support, $valid, true ) ) {
			$mp4_support = 'none';
		}
		if ( $this->sdk_available() ) {
			try {
				$req = new \MuxPhp\Models\UpdateAssetMP4SupportRequest( array(
					'mp4_support' => $mp4_support,
				) );
				$api  = new \MuxPhp\Api\AssetsApi( null, $this->sdk_config() );
				$resp = $api->updateAssetMp4Support( $asset_id, $req );
				return $this->sdk_object_to_array( $resp->getData() );
			} catch ( \Throwable $e ) {
				return $this->sdk_error_to_wp( $e );
			}
		}
		return $this->request( 'PUT', '/video/v1/assets/' . rawurlencode( $asset_id ) . '/mp4-support', array(
			'mp4_support' => $mp4_support,
		) );
	}

	// -------------------------------------------------------------------------
	// Webhook signature verification.
	//
	// MUX signs webhooks with HMAC-SHA256(timestamp.body) using the webhook
	// signing secret, sent as `Mux-Signature: t={ts},v1={hex}`.
	// https://www.mux.com/docs/core/listen-for-webhooks
	// -------------------------------------------------------------------------

	public static function verify_webhook( $body_raw, $signature_header, $secret, $tolerance_seconds = 300 ) {
		if ( '' === (string) $signature_header || '' === (string) $secret ) {
			return false;
		}

		$pairs = array();
		foreach ( explode( ',', $signature_header ) as $kv ) {
			$parts = explode( '=', trim( $kv ), 2 );
			if ( 2 === count( $parts ) ) {
				$pairs[ $parts[0] ] = $parts[1];
			}
		}

		if ( ! isset( $pairs['t'] ) || ! isset( $pairs['v1'] ) ) {
			return false;
		}

		$timestamp  = (int) $pairs['t'];
		$signature  = (string) $pairs['v1'];

		if ( $tolerance_seconds > 0 && abs( time() - $timestamp ) > $tolerance_seconds ) {
			return false;
		}

		$signed_payload = $timestamp . '.' . $body_raw;
		$expected       = hash_hmac( 'sha256', $signed_payload, $secret );

		return hash_equals( $expected, $signature );
	}

	// -------------------------------------------------------------------------
	// Encryption helpers for the token secret.
	//
	// We can't truly secure something the running PHP process must read, but
	// keeping the raw token out of the wp_options table at rest helps a little.
	// -------------------------------------------------------------------------

	public static function encrypt( $plaintext ) {
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return base64_encode( $plaintext );
		}
		$key = self::derive_key();
		$iv  = openssl_random_pseudo_bytes( 16 );
		$ct  = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $ct ) {
			return base64_encode( $plaintext );
		}
		return 'enc1:' . base64_encode( $iv . $ct );
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored ) {
			return '';
		}
		if ( strpos( $stored, 'enc1:' ) !== 0 ) {
			// Backwards-compat: a value saved before encryption was added.
			$decoded = base64_decode( $stored, true );
			return false === $decoded ? $stored : $decoded;
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$blob = base64_decode( substr( $stored, 5 ), true );
		if ( false === $blob || strlen( $blob ) < 17 ) {
			return '';
		}
		$iv  = substr( $blob, 0, 16 );
		$ct  = substr( $blob, 16 );
		$key = self::derive_key();
		$pt  = openssl_decrypt( $ct, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		return false === $pt ? '' : $pt;
	}

	private static function derive_key() {
		$base = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'pkwy-mux-fallback';
		return hash( 'sha256', $base . '|pkwy-mux', true );
	}

	/**
	 * Verifies that the encryption layer is round-tripping correctly on this
	 * host. Used by the Diagnostics tab to confirm we're not silently
	 * corrupting the saved Token Secret.
	 */
	public static function self_test_encryption() {
		$probe = 'pkwy-mux-' . wp_generate_password( 24, false );
		$enc   = self::encrypt( $probe );
		$dec   = self::decrypt( $enc );
		return ( $dec === $probe );
	}

	/**
	 * Returns the length of the *decrypted* token secret as currently stored.
	 * Used for diagnostics — never returns the secret itself.
	 */
	public static function stored_secret_length() {
		$opts   = get_option( PKWY_MUX_OPT_KEY );
		$stored = ( is_array( $opts ) && isset( $opts['mux_token_secret'] ) ) ? $opts['mux_token_secret'] : '';
		if ( '' === $stored ) {
			return 0;
		}
		return strlen( self::decrypt( $stored ) );
	}
}
