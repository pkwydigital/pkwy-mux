<?php
/**
 * Extends Salient's own WPBakery elements with a "MUX Stream" picker:
 *   - vc_row                  → MUX background video
 *   - vc_section              → MUX background video (WPBakery's native section
 *                               wrapper; usually contains 1+ vc_row inside)
 *   - full_width_section      → MUX background video
 *   - nectar_video_lightbox   → opens an inline <mux-player> instead of YT/Vimeo
 *
 * Editors keep using elements they know — they just have a new field on each
 * one that points at a Stream. When set, we post-process the rendered output
 * to inject <mux-video> / <mux-player> in the right place.
 *
 * Why post-process instead of intercepting earlier? WPBakery shortcodes run
 * via `do_shortcode_tag`, and Salient's row/section templates are 200–800
 * lines we don't want to fork. Filtering the rendered HTML lets us keep the
 * theme's wrappers, color overlays, lazy-load logic, and mobile fallbacks
 * intact while swapping just the inner <video> source. Background videos
 * use plain <video class="nectar-video-bg"> + HLS.js (matches Salient's own
 * native video-bg DOM, so theme CSS applies). Lightbox embeds use <mux-player>.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VC_Salient_Extensions {

	/** Per-request counter for unique inline element IDs. */
	private static $instance_counter = 0;

	public function hooks() {
		// Hook on vc_before_init priority 999 — same hook Salient uses for
		// its row video-bg vc_add_param calls (priority 10), just later. Two
		// reasons:
		//   1. vc_after_init doesn't necessarily fire on every admin page
		//      (e.g. our plugin settings page), so our params would never
		//      register there.
		//   2. Calling WPBMap::getParam('vc_row', 'video_mp4') below triggers
		//      vc_row's lean-load + activity replay, making vc_row "live"
		//      before we vc_add_param() to it. That converts our add from
		//      a queued activity into a direct mutateParam — which sticks
		//      reliably.
		add_action( 'vc_before_init', array( $this, 'add_params' ), 999 );

		// Post-process the rendered HTML for the three target elements.
		add_filter( 'do_shortcode_tag', array( $this, 'filter_shortcode_output' ), 10, 4 );
	}

	// -------------------------------------------------------------------------
	// vc_add_param() registrations.
	// -------------------------------------------------------------------------

	public function add_params() {
		if ( ! function_exists( 'vc_add_param' ) ) {
			return;
		}

		// Add to vc_row, full_width_section. We copy the group/tab name from
		// the existing `video_mp4` param so our dropdown lands on the same
		// tab Salient renders its video URL fields on (whatever it's named
		// in this Salient build — usually "Background" or "Video Background").
		$base_param = array(
			'type'        => 'dropdown',
			'heading'     => __( 'MUX Stream Background', 'pkwy-mux' ),
			'param_name'  => 'pkwy_mux_stream',
			'description' => __( 'Optional. Pick a MUX Stream to use as this row\'s background video. Audio streams are not supported as backgrounds.', 'pkwy-mux' ),
			'value'       => VC_Element::stream_choices(),
			'save_always' => true,
		);

		// shortcode_exists() is unreliable in admin — WPBakery registers
		// shortcodes lazily and lean-maps them. The right check is whether
		// vc_add_param exists at all, which we already gated above.

		// MUX Stream Background picker.
		$param = $base_param;
		$param['group'] = self::resolve_video_group( 'vc_row' );
		vc_add_param( 'vc_row', $param );

		$param = $base_param;
		$param['group'] = self::resolve_video_group( 'full_width_section' );
		vc_add_param( 'full_width_section', $param );

		// vc_section is WPBakery's native section wrapper — different from
		// Salient's `full_width_section`. WPBakery exposes a `video_bg` /
		// `video_bg_url` pair on it (YouTube embeds only), with NO group set
		// — so the params live on the General tab. We follow suit, landing
		// our MUX field next to the YouTube field on that General tab.
		$param = $base_param;
		$param['group'] = self::resolve_video_group( 'vc_section' );
		vc_add_param( 'vc_section', $param );

		// Per-row max-resolution override (defaults to plugin setting).
		$res_param_factory = function ( $group ) {
			return array(
				'type'        => 'dropdown',
				'heading'     => __( 'MUX Background Max Resolution', 'pkwy-mux' ),
				'param_name'  => 'pkwy_mux_max_resolution',
				'description' => __( 'Override the global default for this row. Lower = less bandwidth.', 'pkwy-mux' ),
				'group'       => $group,
				'value'       => array(
					__( 'Use plugin default', 'pkwy-mux' ) => '',
					'270p'  => '270p',
					'360p'  => '360p',
					'480p'  => '480p',
					'540p'  => '540p',
					'720p'  => '720p',
					'1080p' => '1080p',
					'1440p (2K)' => '1440p',
					'2160p (4K)' => '2160p',
				),
				'save_always' => true,
				'dependency'  => array( 'element' => 'pkwy_mux_stream', 'not_empty' => true ),
			);
		};
		vc_add_param( 'vc_row',             $res_param_factory( self::resolve_video_group( 'vc_row' ) ) );
		vc_add_param( 'full_width_section', $res_param_factory( self::resolve_video_group( 'full_width_section' ) ) );
		vc_add_param( 'vc_section',         $res_param_factory( self::resolve_video_group( 'vc_section' ) ) );

		// Lightbox override: when set, the nectar_video_lightbox link opens
		// our hidden <mux-player> container instead of a YouTube/Vimeo URL.
		vc_add_param(
			'nectar_video_lightbox',
			array(
				'type'        => 'dropdown',
				'heading'     => __( 'MUX Stream (overrides Video URL)', 'pkwy-mux' ),
				'param_name'  => 'pkwy_mux_stream',
				'description' => __( 'When set, the lightbox opens this MUX Stream instead of the URL above.', 'pkwy-mux' ),
				'value'       => VC_Element::stream_choices(),
				'save_always' => true,
			)
		);
	}

	// -------------------------------------------------------------------------
	// Shortcode output filter — the work happens here.
	// -------------------------------------------------------------------------

	public function filter_shortcode_output( $output, $tag, $attr, $m ) {

		$is_background = in_array( $tag, array( 'vc_row', 'vc_section', 'full_width_section' ), true );
		$attr          = is_array( $attr ) ? $attr : array();
		$chosen        = isset( $attr['pkwy_mux_stream'] ) ? $attr['pkwy_mux_stream'] : '';

		if ( $is_background ) {
			$stream_id = Render::resolve_post_id( $chosen );
			$filtered  = apply_filters( 'pkwy_mux_background_stream_id', $stream_id, $tag, $attr );
			if ( $filtered !== $stream_id && is_scalar( $filtered ) ) {
				$stream_id = Render::resolve_post_id( $filtered );
			}
		} elseif ( empty( $chosen ) ) {
			return $output;
		} else {
			$stream_id = Render::resolve_post_id( $chosen );
		}
		if ( $stream_id <= 0 ) {
			return $output;
		}

		$playback_id = (string) get_post_meta( $stream_id, PKWY_MUX_META_PLAYBACK_ID, true );
		if ( '' === $playback_id ) {
			return $output;
		}

		$media_type = (string) get_post_meta( $stream_id, PKWY_MUX_META_MEDIA_TYPE, true );

		switch ( $tag ) {

			case 'vc_row':
			case 'vc_section':
			case 'full_width_section':
				if ( 'audio' === $media_type ) {
					// Audio can't be a background. Silently no-op for visitors;
					// surface a notice to logged-in editors.
					return $output . self::editor_only_notice( __( 'PKWY MUX: audio streams cannot be used as a row/section background.', 'pkwy-mux' ) );
				}
				return $this->inject_row_background( $output, $tag, $attr, $stream_id, $playback_id );

			case 'nectar_video_lightbox':
				return $this->rewrite_lightbox_target( $output, $stream_id, $playback_id, $media_type );
		}

		return $output;
	}

	// -------------------------------------------------------------------------
	// vc_row + full_width_section — inject MUX background.
	// -------------------------------------------------------------------------

	/**
	 * Two paths:
	 *   A. Salient already rendered `<video class="nectar-video-bg">` because
	 *      `video_bg=true` was set → swap the inner sources for our HLS URL.
	 *   B. Salient skipped the video wrapper entirely → inject a fresh
	 *      .nectar-video-wrap > .nectar-video-inner > <mux-video> right after
	 *      the row's opening tag.
	 */
	private function inject_row_background( $output, $tag, $attr, $stream_id, $playback_id ) {

		self::enqueue_bg_video_assets();

		$poster = Render::poster_url( $stream_id, $playback_id, array( 'context' => 'background' ) );

		// Resolve max-resolution: per-row override → plugin default → none.
		$row_max_res = isset( $attr['pkwy_mux_max_resolution'] ) ? Render::sanitize_resolution( $attr['pkwy_mux_max_resolution'] ) : '';
		if ( '' === $row_max_res ) {
			$settings    = Plugin::settings();
			$row_max_res = isset( $settings['default_bg_max_resolution'] ) ? Render::sanitize_resolution( $settings['default_bg_max_resolution'] ) : '';
		}

		// Render a plain <video class="nectar-video-bg">, identical in shape
		// to Salient's own video bg. Our public JS attaches HLS.js and
		// appends ?max_resolution=… to the playlist URL based on the data
		// attr below. We deliberately don't use <mux-video> here — Salient's
		// CSS for .nectar-video-bg was written for native <video> and a Web
		// Component host doesn't fully inherit it.
		$attributes = array(
			'class'                  => 'nectar-video-bg pkwy-mux-bg',
			'data-pkwy-mux-playback' => $playback_id,
		);
		if ( '' !== $row_max_res ) {
			$attributes['data-pkwy-mux-max-resolution'] = $row_max_res;
		}
		$attributes += self::background_defaults();
		if ( '' !== $poster ) {
			$attributes['poster'] = $poster;
		}
		$mux_video = self::background_video( $attributes, array( 'type' => 'row', 'stream_id' => $stream_id, 'tag' => $tag, 'attr' => $attr ) );

		// Path A: Salient rendered <video class="nectar-video-bg ..."> — swap.
		// Match the whole element (greedy, but constrained by closing tag).
		$re_video = '#<video\b[^>]*class="[^"]*\bnectar-video-bg\b[^"]*"[^>]*>.*?</video>#si';
		if ( preg_match( $re_video, $output ) ) {
			// A callback, so a $1 or a backslash in the video markup is printed as written.
			$replaced = preg_replace_callback( $re_video, function () use ( $mux_video ) { return $mux_video; }, $output, 1 );
			if ( null !== $replaced && $replaced !== $output ) {
				return $replaced;
			}
		}

		// Path B: no video element found — inject after the row's opening tag.
		$wrapper = sprintf(
			'<div class="video-color-overlay row-bg-layer pkwy-mux-bg-overlay" data-color=""></div>' .
			'<div class="nectar-video-wrap row-bg-layer pkwy-mux-bg-wrap">' .
				'<div class="nectar-video-inner">%s</div>' .
			'</div>',
			$mux_video
		);

		// vc_row renders something like:
		//   <div class="vc_row wpb_row vc_row-fluid ..."><div class="row-bg-wrap">...
		// full_width_section: <div class="full-width-section ...">
		// vc_section: <section class="vc_section ..."> — note the different
		// element name AND that vc_section's CSS doesn't naturally include
		// position:relative, so we ALSO inject a marker class onto the
		// opening tag (`pkwy-mux-has-bg`) that our CSS uses to provide the
		// positioning context.
		if ( 'vc_row' === $tag ) {
			$re_open  = '#(<div\b[^>]*class="[^"]*\bvc_row\b[^"]*"[^>]*>)#i';
			$callback = function ( $m ) use ( $wrapper ) { return $m[1] . $wrapper; };
		} elseif ( 'full_width_section' === $tag ) {
			$re_open  = '#(<div\b[^>]*class="[^"]*\bfull-width-section\b[^"]*"[^>]*>)#i';
			$callback = function ( $m ) use ( $wrapper ) { return $m[1] . $wrapper; };
		} else {
			// vc_section — append `pkwy-mux-has-bg` to the existing class list.
			$re_open  = '#(<section\b[^>]*\bclass=")([^"]*)("[^>]*>)#i';
			$callback = function ( $m ) use ( $wrapper ) {
				return $m[1] . $m[2] . ' pkwy-mux-has-bg' . $m[3] . $wrapper;
			};
		}

		$count    = 0;
		$replaced = preg_replace_callback( $re_open, $callback, $output, 1, $count );
		if ( $count > 0 && null !== $replaced ) {
			return $replaced;
		}

		// Last resort: prepend.
		return $wrapper . $output;
	}

	// -------------------------------------------------------------------------
	// nectar_video_lightbox — replace href + append inline target.
	// -------------------------------------------------------------------------

	/**
	 * Rewrite every `<a class="... nectar_video_lightbox ...">` href to point
	 * at our hidden <mux-player> container, and append the container so
	 * Salient's Magnific Popup `.pp` handler can open it.
	 */
	private function rewrite_lightbox_target( $output, $stream_id, $playback_id, $media_type ) {

		Render::enqueue_player_assets();
		self::$instance_counter++;
		$inline_id = 'pkwy-mux-inline-' . $stream_id . '-l' . self::$instance_counter;

		// Rewrite href on the lightbox anchor (handles both single and double quotes).
		$re_a = '#(<a\b[^>]*\bclass="[^"]*\bnectar_video_lightbox\b[^"]*"[^>]*)\bhref=(\"[^\"]*\"|\'[^\']*\')([^>]*>)#i';
		$replaced = preg_replace_callback(
			$re_a,
			function ( $mm ) use ( $inline_id ) {
				$pre  = $mm[1];
				$post = $mm[3];
				return $pre . 'href="#' . $inline_id . '"' . $post;
			},
			$output,
			1
		);
		if ( null === $replaced || $replaced === $output ) {
			// Try the alternate ".pp" anchor pattern that Salient uses sometimes.
			$re_pp = '#(<a\b[^>]*\bclass="[^"]*\bpp\b[^"]*"[^>]*)\bhref=(\"[^\"]*\"|\'[^\']*\')([^>]*>)#i';
			$replaced = preg_replace_callback(
				$re_pp,
				function ( $mm ) use ( $inline_id ) {
					$pre  = $mm[1];
					$post = $mm[3];
					return $pre . 'href="#' . $inline_id . '"' . $post;
				},
				$output,
				1
			);
			if ( null === $replaced ) {
				$replaced = $output;
			}
		}

		// Build the player attributes via Render's helper (so Mux Data + poster + audio chrome are consistent).
		$args = array(
			'display'   => ( 'audio' === $media_type ) ? 'audio' : 'video',
			'autoplay'  => false,
			'muted'     => false,
			'loop'      => false,
			'captions'  => true,
			'aspect_ratio' => '',
		);
		$inline = Render::stream( $stream_id, $args );
		// Replace the wrapper's class so we hide it as a popup target.
		$inline = str_replace( 'class="pkwy-mux ', 'class="pkwy-mux-lightbox-target mfp-hide pkwy-mux ', $inline );
		// Wrap with our id so the anchor's hash href finds it.
		$hidden = '<div id="' . esc_attr( $inline_id ) . '" class="pkwy-mux-lightbox-target mfp-hide" aria-hidden="true">' . $inline . '</div>';

		return Extend::filter( 'pkwy_mux_lightbox_html', $replaced . $hidden, $stream_id, array_merge( $args, array( 'display' => 'nectar_video_lightbox' ) ) );
	}

	// -------------------------------------------------------------------------
	// Helpers.
	// -------------------------------------------------------------------------

	/** What every background <video> carries: silent, looping, starting by itself. */
	public static function background_defaults() {
		return array(
			'width'       => '1800',
			'height'      => '700',
			'preload'     => 'auto',
			'loop'        => true,
			'autoplay'    => true,
			'muted'       => true,
			'playsinline' => true,
		);
	}

	/**
	 * The <video> for a row background.
	 *
	 * @param array $attributes name => value, escaped after filtering.
	 * @param array $context    type ('row' or 'random_pool'), stream_id (0 for a
	 *                          pool), tag, attr (the row's shortcode attributes).
	 */
	public static function background_video( array $attributes, array $context ) {
		$attributes = Extend::filter( 'pkwy_mux_background_attributes', $attributes, $context );
		return Extend::call( 'pkwy_mux_background_video_html', array( $attributes, $context ), array( __CLASS__, 'default_background_video' ) );
	}

	/** Built-in version of pkwy_mux_background_video_html(). */
	public static function default_background_video( $attributes, $context = array() ) {
		return '<video ' . Extend::attributes( $attributes ) . '></video>';
	}

	/**
	 * Read the group/tab name of an existing param on a registered shortcode.
	 * Returns the literal group string, OR an empty string if the param
	 * exists but has no group (= General tab), OR null if no matching param
	 * is registered. Callers distinguish those three cases.
	 *
	 * @param string|array $param_name One name or an ordered list — first match wins.
	 * @return string|null
	 */
	private static function group_of( $shortcode, $param_name ) {
		if ( ! class_exists( 'WPBMap' ) ) { return null; }
		$names = (array) $param_name;
		foreach ( $names as $name ) {
			$existing = \WPBMap::getParam( $shortcode, $name );
			if ( is_array( $existing ) ) {
				// Param exists — return its group (string), or '' when no
				// group is set (default General tab).
				return isset( $existing['group'] ) && is_string( $existing['group'] ) ? $existing['group'] : '';
			}
		}
		return null;
	}

	/**
	 * Pick the right tab/group for our MUX Stream Background param so it
	 * lands next to the host element's existing video URL fields.
	 *
	 *   - vc_row / full_width_section: Salient sets `video_mp4` on its
	 *     "Background" tab. We follow.
	 *   - vc_section: WPBakery's `video_bg` has no group set, so it lives
	 *     on the General tab. We follow.
	 *   - Anything else: fall back to the literal string "Background"
	 *     (matches Salient's row tab name across versions).
	 */
	private static function resolve_video_group( $shortcode ) {
		$detected = self::group_of( $shortcode, array( 'video_mp4', 'video_webm', 'video_ogv', 'video_bg', 'video_external' ) );
		if ( null === $detected ) {
			return 'Background';
		}
		return $detected;
	}

	/**
	 * Enqueue the assets needed for a `<video class="nectar-video-bg">` with
	 * a MUX HLS source: hls.js + our public JS that wires them together.
	 */
	public static function enqueue_bg_video_assets() {
		if ( wp_script_is( 'pkwy-mux-hls', 'registered' ) ) {
			wp_enqueue_script( 'pkwy-mux-hls' );
		}
		if ( wp_script_is( 'pkwy-mux-public', 'registered' ) ) {
			wp_enqueue_script( 'pkwy-mux-public' );
		}
		if ( wp_style_is( 'pkwy-mux-player-css', 'registered' ) ) {
			wp_enqueue_style( 'pkwy-mux-player-css' );
		}
	}

	/**
	 * @deprecated 0.3.0 Use enqueue_bg_video_assets() instead. Kept for
	 *                   any callers we missed during the switch.
	 */
	public static function enqueue_mux_video() {
		self::enqueue_bg_video_assets();
	}

	public static function editor_only_notice( $msg ) {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<div class="pkwy-mux-placeholder pkwy-mux-placeholder--missing">' . esc_html( $msg ) . '</div>';
	}
}

