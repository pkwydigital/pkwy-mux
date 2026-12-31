<?php
/**
 * Stream renderer — single source of truth for turning a Stream post into HTML.
 *
 * Used by:
 *   - the [pkwy_mux] shortcode
 *   - the pkwy_mux_stream WPBakery element
 *   - the playlist renderer
 *   - Pass 3's vc_row / full_width_section / nectar_video_lightbox enhancements
 *
 * Display modes:
 *   auto                — resolves to 'audio' or 'video' based on the stream's media_type
 *   video               — <mux-player> with default video chrome
 *   audio               — <mux-player audio> (no viewport, audio-style controls)
 *   salient_lightbox    — Salient-style play button that opens an inline <mux-player>
 *                         in the theme's existing Magnific Popup lightbox via .pp
 *   inline_self_hosted  — Salient's nectar_video_player_self_hosted markup
 *                         (so site CSS for that element applies as-is)
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Render {

	/** Per-request counter for unique inline-element IDs. */
	private static $instance_counter = 0;

	/**
	 * Render a Stream and return HTML.
	 *
	 * @param int|string $post_or_slug  Post ID, slug, or post_name string.
	 * @param array      $args
	 * @return string
	 */
	public static function stream( $post_or_slug, $args = array() ) {

		$post_id = self::resolve_post_id( $post_or_slug );
		if ( ! $post_id ) {
			return self::placeholder_not_found();
		}

		$defaults = self::default_args();
		$args     = wp_parse_args( $args, $defaults );
		$args     = wp_parse_args( Extend::filter( 'pkwy_mux_render_args', $args, $post_id ), $defaults );

		$playback_id = (string) get_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, true );
		if ( '' === $playback_id ) {
			return self::placeholder_not_ready( $post_id );
		}

		$media_type = (string) get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true );
		if ( '' === $media_type ) {
			$media_type = 'video';
		}

		// Resolve display.
		$display = $args['display'];
		if ( 'auto' === $display ) {
			$display = $media_type;
		}
		if ( ! in_array( $display, array( 'video', 'audio', 'salient_lightbox', 'inline_self_hosted' ), true ) ) {
			$display = 'video';
		}

		// Audio cannot meaningfully be a lightbox-launched video — switch to inline audio.
		if ( 'audio' === $media_type && 'salient_lightbox' === $display ) {
			$display = 'audio';
		}

		// Make sure the player web component scripts are queued.
		self::enqueue_player_assets();

		$args['display'] = $display;
		$call            = array( $post_id, $playback_id, $media_type, $args );

		switch ( $display ) {
			case 'salient_lightbox':
				$html = Extend::call( 'pkwy_mux_render_lightbox', $call, array( __CLASS__, 'default_lightbox' ) );
				$html = Extend::filter( 'pkwy_mux_lightbox_html', $html, $post_id, $args );
				break;

			case 'inline_self_hosted':
				$html = Extend::call( 'pkwy_mux_render_inline_player', $call, array( __CLASS__, 'default_inline_player' ) );
				break;

			default:
				$html = Extend::call( 'pkwy_mux_render_player', $call, array( __CLASS__, 'default_player' ) );
		}

		return Extend::filter( 'pkwy_mux_stream_html', $html, $post_id, $args );
	}

	/** Every argument stream() understands, with its default. */
	public static function default_args() {
		return array(
			'display'        => 'auto',
			'autoplay'       => false,
			'muted'          => false,
			'loop'           => false,
			'poster'         => '',         // override: URL or attachment ID
			'aspect_ratio'   => '',         // '', '16/9', '9/16', '4/3', '1/1'
			'primary_color'  => '',         // CSS color, maps to mux-player --media-primary-color
			'accent_color'   => '',         // ditto, --media-accent-color
			'captions'       => true,       // show CC toggle
			'class'          => '',
			'max_resolution' => '',         // '', '270p', '360p', ..., '2160p' — Mux playback modifier
			'min_resolution' => '',         // ditto
			'play_button_style' => 'play_button', // for salient_lightbox mode
			'play_button_color' => 'Accent-Color',
			'play_button_size'  => 'default',
			'border_radius'     => 'none',
			'box_shadow'        => '',
			'preview_image'     => '',     // for salient_lightbox modes that use a poster
			'link_text'         => '',     // for play_button_with_text mode
		);
	}

	// -------------------------------------------------------------------------
	// Display modes.
	// -------------------------------------------------------------------------

	/**
	 * Standard <mux-player> embed (video or audio chrome).
	 * Built-in version of pkwy_mux_render_player().
	 */
	public static function default_player( $post_id, $playback_id, $media_type, $args = array() ) {

		$args         = wp_parse_args( $args, self::default_args() );
		$audio_chrome = 'audio' === $args['display'];
		$attrs = self::common_player_attrs( $post_id, $playback_id, $args, $audio_chrome );

		$wrapper_classes = array(
			'pkwy-mux',
			'pkwy-mux--' . ( $audio_chrome ? 'audio' : 'video' ),
			'nectar-video-self-hosted-wrap', // borrows Salient sizing/layout
		);
		if ( '' !== (string) $args['class'] ) {
			$wrapper_classes[] = sanitize_html_class( $args['class'] );
		}
		$wrapper_classes = Extend::filter( 'pkwy_mux_player_classes', $wrapper_classes, $post_id, $args );

		$style = '';
		// Aspect-ratio decision tracks the rendered chrome, not the underlying
		// media type. A user can force display="audio" on a video stream — in
		// that case we want NO aspect-ratio so the audio chrome (~60-80px tall)
		// doesn't sit inside a 16:9 box with empty space below it.
		$effective_type = $audio_chrome ? 'audio' : 'video';
		$ar    = self::sanitize_aspect_ratio( $args['aspect_ratio'], $effective_type );
		if ( '' !== $ar ) {
			$style .= 'aspect-ratio:' . esc_attr( $ar ) . ';';
		}
		$css_vars = self::color_css_vars( $args );
		if ( '' !== $css_vars ) {
			$style .= $css_vars;
		}
		if ( '' !== $style ) {
			$style = ' style="' . esc_attr( $style ) . '"';
		}

		return sprintf(
			'<div class="%1$s"%2$s><mux-player %3$s></mux-player>%4$s</div>',
			esc_attr( implode( ' ', array_filter( $wrapper_classes ) ) ),
			$style,
			$attrs,
			self::download_link_html( $post_id, $playback_id, $media_type )
		);
	}

	/**
	 * Render a "Download" link if the editor opted into MP4 static renditions
	 * AND Mux has finished generating them. Returns empty string otherwise so
	 * callers can safely concatenate.
	 */
	private static function download_link_html( $post_id, $playback_id, $media_type ) {
		$allow = (string) get_post_meta( $post_id, PKWY_MUX_META_ALLOW_DOWNLOAD, true );
		if ( '1' !== $allow ) {
			return '';
		}
		$status = (string) get_post_meta( $post_id, PKWY_MUX_META_STATIC_RENDS, true );
		if ( 'ready' !== $status ) {
			return '';
		}
		if ( '' === (string) $playback_id ) {
			return '';
		}
		$url = ( 'audio' === $media_type )
			? 'https://stream.mux.com/' . rawurlencode( (string) $playback_id ) . '/audio.m4a'
			: 'https://stream.mux.com/' . rawurlencode( (string) $playback_id ) . '/high.mp4';
		$label = ( 'audio' === $media_type )
			? __( 'Download audio', 'pkwy-mux' )
			: __( 'Download video', 'pkwy-mux' );
		$html = sprintf(
			'<p class="pkwy-mux-download"><a href="%1$s" download rel="noopener">%2$s</a></p>',
			esc_url( $url ),
			esc_html( $label )
		);
		return Extend::filter( 'pkwy_mux_download_link', $html, $post_id, $url, $media_type );
	}

	/**
	 * Salient-style play button that opens an inline <mux-player> via the theme's
	 * Magnific Popup lightbox handler (`.pp` class).
	 * Built-in version of pkwy_mux_render_lightbox().
	 */
	public static function default_lightbox( $post_id, $playback_id, $media_type, $args = array() ) {

		$args = wp_parse_args( $args, self::default_args() );
		self::$instance_counter++;
		$inline_id = 'pkwy-mux-inline-' . $post_id . '-' . self::$instance_counter;

		$attrs = self::common_player_attrs( $post_id, $playback_id, $args, false );

		// Hidden inline container that .pp opens.
		$hidden = sprintf(
			'<div id="%1$s" class="pkwy-mux-lightbox-target mfp-hide" aria-hidden="true">' .
				'<mux-player %2$s></mux-player>' .
			'</div>',
			esc_attr( $inline_id ),
			$attrs
		);

		$style       = sanitize_key( (string) $args['play_button_style'] );
		$valid_styles = array( 'play_button', 'play_button_with_text', 'play_button_2', 'play_button_mouse_follow', 'nectar-button' );
		if ( ! in_array( $style, $valid_styles, true ) ) {
			$style = 'play_button';
		}
		$color    = strtolower( sanitize_text_field( (string) $args['play_button_color'] ) );
		$radius   = sanitize_text_field( (string) $args['border_radius'] );
		$shadow   = sanitize_text_field( (string) $args['box_shadow'] );
		$btn_size = sanitize_key( (string) $args['play_button_size'] );

		$href      = '#' . $inline_id;
		$svg_play  = '<svg role="none" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="600px" height="800px" x="0px" y="0px" viewBox="0 0 600 800" enable-background="new 0 0 600 800" xml:space="preserve"><path fill="none" d="M0-1.79v800L600,395L0-1.79z"></path></svg>';
		$sr_text   = '<span class="screen-reader-text">' . esc_html__( 'Play Video', 'pkwy-mux' ) . '</span>';
		$play_glyph = '<span class="play"><span class="inner-wrap inner">' . $svg_play . '</span></span>';

		$link_text = wp_kses_post( (string) $args['link_text'] );

		$inner = '';
		if ( 'nectar-button' === $style ) {
			$inner = $sr_text . $link_text;
		} elseif ( 'play_button_with_text' === $style ) {
			$inner = $sr_text . $play_glyph . '<span class="link-text"><p>' . $link_text . '</p></span>';
		} else {
			$inner = $sr_text . $play_glyph;
		}

		// "play_button_2" + "play_button_mouse_follow" need an outer .nectar-video-box wrapper
		// + a preview <img>, matching nectar_video_lightbox.php's exact DOM.
		$open_wrapper  = '';
		$close_wrapper = '';
		if ( in_array( $style, array( 'play_button_2', 'play_button_mouse_follow' ), true ) ) {
			$preview = self::poster_url( $post_id, $playback_id, array( 'override' => $args['preview_image'], 'context' => 'lightbox_preview' ) );
			$img_tag = '' !== $preview ? '<img src="' . esc_url( $preview ) . '" alt="' . esc_attr__( 'video preview', 'pkwy-mux' ) . '" />' : '';
			$open_wrapper = sprintf(
				'<div class="nectar-video-box" data-color="%1$s" data-play-button-size="%2$s" data-border-radius="%3$s" data-hover="%4$s" data-shadow="%5$s"><div class="inner-wrap"><a href="%6$s" class="full-link pp">%7$s</a>%8$s',
				esc_attr( $color ),
				esc_attr( $btn_size ),
				esc_attr( $radius ),
				'default',
				esc_attr( $shadow ),
				esc_url( $href ),
				$sr_text,
				$img_tag
			);
			$close_wrapper = '</div></div>';
		}

		$button = sprintf(
			'<a href="%1$s" data-style="default" data-color="%2$s" class="%3$s large nectar_video_lightbox pp pkwy-mux-lightbox-trigger" data-pkwy-mux-target="%4$s"><span>%5$s</span></a>',
			esc_url( $href ),
			esc_attr( $color ),
			esc_attr( $style ),
			esc_attr( $inline_id ),
			$inner
		);

		$wrapper_classes = array( 'pkwy-mux', 'pkwy-mux--lightbox' );
		if ( '' !== (string) $args['class'] ) {
			$wrapper_classes[] = sanitize_html_class( $args['class'] );
		}
		$wrapper_classes = Extend::filter( 'pkwy_mux_player_classes', $wrapper_classes, $post_id, $args );

		return sprintf(
			'<div class="%1$s">%2$s%3$s%4$s%5$s</div>',
			esc_attr( implode( ' ', $wrapper_classes ) ),
			$open_wrapper,
			$button,
			$close_wrapper,
			$hidden
		);
	}

	/**
	 * Inline player wrapped in Salient's `nectar_video_player_self_hosted` DOM
	 * so the theme's existing CSS (border-radius, shadow, aspect-ratio classes)
	 * applies without the plugin re-styling anything.
	 * Built-in version of pkwy_mux_render_inline_player().
	 */
	public static function default_inline_player( $post_id, $playback_id, $media_type, $args = array() ) {

		$args = wp_parse_args( $args, self::default_args() );
		$audio_chrome = ( 'audio' === $media_type );
		$attrs = self::common_player_attrs( $post_id, $playback_id, $args, $audio_chrome );

		$el_classes = array(
			'pkwy-mux',
			'pkwy-mux--inline',
			'pkwy-mux--' . ( $audio_chrome ? 'audio' : 'video' ),
			'nectar_video_player_self_hosted',
			'wpb_video_widget',
			'wpb_content_element',
			'vc_clearfix',
		);
		$radius = sanitize_text_field( (string) $args['border_radius'] );
		$shadow = sanitize_text_field( (string) $args['box_shadow'] );
		if ( '' !== (string) $args['class'] ) {
			$el_classes[] = sanitize_html_class( $args['class'] );
		}
		$el_classes = Extend::filter( 'pkwy_mux_player_classes', $el_classes, $post_id, $args );

		$style = self::color_css_vars( $args );
		$effective_type = $audio_chrome ? 'audio' : 'video';
		$ar    = self::sanitize_aspect_ratio( $args['aspect_ratio'], $effective_type );
		if ( '' !== $ar ) {
			$style .= 'aspect-ratio:' . esc_attr( $ar ) . ';';
		}
		$style_attr = '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '';

		return sprintf(
			'<div class="%1$s" data-border-radius="%2$s" data-shadow="%3$s"%4$s>' .
				'<div class="wpb_wrapper"><div class="wpb_video_wrapper">' .
					'<mux-player %5$s></mux-player>' .
				'</div></div>' .
			'</div>',
			esc_attr( implode( ' ', $el_classes ) ),
			esc_attr( $radius ),
			esc_attr( $shadow ),
			$style_attr,
			$attrs
		);
	}

	// -------------------------------------------------------------------------
	// Helpers.
	// -------------------------------------------------------------------------

	/**
	 * Build the attribute string used by every <mux-player> we render.
	 */
	private static function common_player_attrs( $post_id, $playback_id, $args, $audio_chrome ) {

		$settings = Plugin::settings();
		$env_key  = isset( $settings['mux_env_key'] ) ? $settings['mux_env_key'] : '';

		$post     = get_post( $post_id );
		$title    = $post ? $post->post_title : '';

		$user_id = get_current_user_id();
		$viewer  = $user_id > 0 ? (string) $user_id : 'anon';

		// Primary stream category, if any — used for Mux Data video_series.
		$series = '';
		$terms  = get_the_terms( $post_id, PKWY_MUX_TAX_CATEGORY );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$series = $terms[0]->slug;
		}

		// Poster.
		$poster = self::poster_url( $post_id, $playback_id, array( 'override' => $args['poster'], 'context' => 'player' ) );

		$bool = function ( $v ) {
			return ( true === $v || 'true' === $v || '1' === $v || 1 === $v );
		};

		$attrs = array();
		$attrs['playback-id'] = $playback_id;
		$attrs['stream-type'] = 'on-demand';
		// Hide the playback-rate button. Mux Player hides the rate selector
		// when the `playbackrates` list has fewer than 2 values, so we set it
		// to a single rate. (CSS ::part() rules are kept as a fallback in
		// player.css for any version that ignores this.)
		$attrs['playbackrates'] = '1';
		$attrs['class'] = 'pkwy-mux-no-rate';
		if ( $audio_chrome ) {
			$attrs['audio'] = true;
		}
		if ( $bool( $args['autoplay'] ) ) {
			$attrs['autoplay'] = true;
		}
		if ( $bool( $args['muted'] ) || $bool( $args['autoplay'] ) ) {
			// Browsers block autoplay-with-sound; force muted when autoplay is on.
			$attrs['muted'] = true;
		}
		if ( $bool( $args['loop'] ) ) {
			$attrs['loop'] = true;
		}
		if ( ! $bool( $args['captions'] ) ) {
			$attrs['no-captions'] = true;
		}
		if ( ! $audio_chrome && '' !== $poster ) {
			$attrs['poster'] = $poster;
		}
		if ( '' !== $env_key ) {
			$attrs['metadata-env-key'] = $env_key;
		}
		$attrs['metadata-video-id'] = (string) $post_id;
		if ( '' !== $title ) {
			$attrs['metadata-video-title'] = $title;
		}
		if ( '' !== $series ) {
			$attrs['metadata-video-series'] = $series;
		}
		$attrs['metadata-viewer-user-id'] = $viewer;

		// Resolution constraints. mux-player attribute names use hyphens
		// (kebab-case); for raw HLS URLs the equivalent params use underscores.
		$max_res = self::sanitize_resolution( $args['max_resolution'] );
		$min_res = self::sanitize_resolution( $args['min_resolution'] );
		if ( '' !== $max_res ) {
			$attrs['max-resolution'] = $max_res;
		}
		if ( '' !== $min_res ) {
			$attrs['min-resolution'] = $min_res;
		}

		$attrs = Extend::filter( 'pkwy_mux_player_attributes', $attrs, $post_id, $args );
		return Extend::attributes( $attrs, array( 'poster' ) );
	}

	/**
	 * Validate a resolution value against Mux's published list.
	 *
	 * @return string The value or '' if invalid.
	 */
	public static function sanitize_resolution( $value ) {
		$valid = array( '270p', '360p', '480p', '540p', '720p', '1080p', '1440p', '2160p' );
		$value = strtolower( trim( (string) $value ) );
		return in_array( $value, $valid, true ) ? $value : '';
	}

	/**
	 * Translate args into CSS custom properties for mux-player.
	 *
	 * If no primary/accent color is explicitly passed, fall back to the
	 * Salient theme's accent color so embeds match site styling out of the
	 * box. Editors can still override per-embed.
	 */
	private static function color_css_vars( $args ) {
		$primary = (string) $args['primary_color'];
		$accent  = (string) $args['accent_color'];

		// If a Salient-style colorname was passed (e.g. "Accent-Color"),
		// resolve it to a real CSS color.
		if ( '' !== $primary && ! self::looks_like_color( $primary ) ) {
			$resolved = Salient_Theme::color_value_from_slug( $primary );
			$primary  = '' !== $resolved ? $resolved : '';
		}
		if ( '' !== $accent && ! self::looks_like_color( $accent ) ) {
			$resolved = Salient_Theme::color_value_from_slug( $accent );
			$accent   = '' !== $resolved ? $resolved : '';
		}

		// Fall back to Salient's accent color when nothing's specified.
		if ( '' === $accent ) {
			$theme = Salient_Theme::colors();
			if ( isset( $theme['accent'] ) && '' !== $theme['accent'] ) {
				$accent = $theme['accent'];
			}
		}

		$css = '';
		if ( '' !== $primary ) {
			$css .= '--media-primary-color:' . esc_attr( $primary ) . ';';
		}
		if ( '' !== $accent ) {
			$css .= '--media-accent-color:' . esc_attr( $accent ) . ';';
		}
		return $css;
	}

	private static function looks_like_color( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) { return false; }
		return ( '#' === $v[0] ) || ( 0 === stripos( $v, 'rgb' ) ) || ( 0 === stripos( $v, 'hsl' ) ) || preg_match( '/^[a-z]+$/i', $v );
	}

	/**
	 * The still image for a stream. Every place that shows one asks here.
	 *
	 * @param array $args Optional:
	 *   - override   string|int  a URL or attachment ID to use first
	 *   - sources    string[]    where to look, in order: custom (the stream's poster
	 *                            field), featured (its featured image), mux (a video frame)
	 *   - width      int         width of a Mux frame, default 1920
	 *   - context    string      player, lightbox_preview, background or archive
	 *   - media_type string      default: the stream's own; audio has no Mux frame
	 * @return string URL or ''.
	 */
	public static function poster_url( $post_id, $playback_id, $args = array() ) {
		$args = wp_parse_args( $args, self::poster_defaults() );
		$url  = Extend::call( 'pkwy_mux_get_poster_url', array( $post_id, $playback_id, $args ), array( __CLASS__, 'default_poster_url' ) );
		return Extend::filter( 'pkwy_mux_poster_url', $url, $post_id, $args );
	}

	private static function poster_defaults() {
		return array(
			'override'   => '',
			'sources'    => array( 'custom', 'featured', 'mux' ),
			'width'      => 1920,
			'context'    => 'player',
			'media_type' => '',
		);
	}

	/** Built-in version of pkwy_mux_get_poster_url(). */
	public static function default_poster_url( $post_id, $playback_id = '', $args = array() ) {

		$args     = wp_parse_args( $args, self::poster_defaults() );
		$override = $args['override'];

		if ( '' !== (string) $override ) {
			if ( is_numeric( $override ) ) {
				$src = wp_get_attachment_image_url( (int) $override, 'large' );
				if ( $src ) { return $src; }
			} elseif ( filter_var( $override, FILTER_VALIDATE_URL ) ) {
				return $override;
			}
		}

		if ( in_array( 'custom', $args['sources'], true ) ) {
			$custom = (int) get_post_meta( $post_id, 'pkwy_stream_poster', true );
			$src    = $custom > 0 ? wp_get_attachment_image_url( $custom, 'large' ) : '';
			if ( $src ) { return $src; }
		}

		if ( in_array( 'featured', $args['sources'], true ) && has_post_thumbnail( $post_id ) ) {
			$src = get_the_post_thumbnail_url( $post_id, 'large' );
			if ( $src ) { return $src; }
		}

		if ( ! in_array( 'mux', $args['sources'], true ) ) {
			return '';
		}
		$media_type = '' !== $args['media_type'] ? $args['media_type'] : (string) get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true );
		if ( 'audio' === $media_type ) {
			return '';
		}
		if ( '' === (string) $playback_id ) {
			$playback_id = (string) get_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, true );
		}
		return self::mux_thumbnail_url( $playback_id, array(
			'width'    => $args['width'],
			'time'     => self::stream_thumb_time( $post_id ),
			'fit_mode' => self::stream_thumb_fit( $post_id ),
		) );
	}

	/**
	 * Build a Mux Image API URL with the requested args.
	 *
	 * Reference: https://docs.mux.com/guides/get-images-from-a-video
	 *
	 * @param string $playback_id Mux public playback ID.
	 * @param array  $args        Optional. Keys recognised:
	 *   - width    int   pixels (default 1920)
	 *   - height   int   pixels
	 *   - time     float seconds into the video (default 0)
	 *   - fit_mode string preserve|stretch|crop|smartcrop|pad
	 *   - animated bool  return an animated webp instead of a still
	 *   - end      float when animated, end-of-window in seconds (default time + 5)
	 *   - fps      int   when animated, frames per second (default 15)
	 * @return string Absolute URL.
	 */
	public static function mux_thumbnail_url( $playback_id, $args = array() ) {
		$playback_id = (string) $playback_id;
		if ( '' === $playback_id ) {
			return '';
		}
		$defaults = array(
			'width'    => 1920,
			'height'   => 0,
			'time'     => 0,
			'fit_mode' => '',
			'animated' => false,
			'end'      => 0,
			'fps'      => 15,
		);
		$args = array_merge( $defaults, $args );
		$args = array_merge( $defaults, Extend::filter( 'pkwy_mux_thumbnail_args', $args, $playback_id ) );

		$endpoint = $args['animated'] ? 'animated.webp' : 'thumbnail.webp';
		$qs       = array();

		if ( (int) $args['width'] > 0 ) {
			$qs['width'] = (int) $args['width'];
		}
		if ( (int) $args['height'] > 0 ) {
			$qs['height'] = (int) $args['height'];
		}

		// Animated and still endpoints take slightly different time params.
		if ( $args['animated'] ) {
			$start = max( 0, (float) $args['time'] );
			$end   = (float) $args['end'];
			if ( $end <= $start ) {
				$end = $start + 5;
			}
			$qs['start'] = self::trim_float( $start );
			$qs['end']   = self::trim_float( $end );
			$qs['fps']   = max( 1, min( 30, (int) $args['fps'] ) );
		} else {
			$qs['time'] = self::trim_float( max( 0, (float) $args['time'] ) );
		}

		if ( '' !== (string) $args['fit_mode'] ) {
			$valid = array( 'preserve', 'stretch', 'crop', 'smartcrop', 'pad' );
			if ( in_array( $args['fit_mode'], $valid, true ) ) {
				$qs['fit_mode'] = $args['fit_mode'];
			}
		}

		return 'https://image.mux.com/' . rawurlencode( $playback_id ) . '/' . $endpoint . ( empty( $qs ) ? '' : '?' . http_build_query( $qs ) );
	}

	/** Trim trailing zeros from a float for compact querystrings. */
	private static function trim_float( $f ) {
		$s = number_format( (float) $f, 3, '.', '' );
		$s = rtrim( rtrim( $s, '0' ), '.' );
		return '' === $s ? '0' : $s;
	}

	/** Read the per-stream thumbnail time (seconds). 0 by default. */
	public static function stream_thumb_time( $post_id ) {
		$t = (string) get_post_meta( (int) $post_id, PKWY_MUX_META_THUMB_TIME, true );
		return ( '' === $t ) ? 0 : max( 0, (float) $t );
	}

	/** Read the per-stream fit mode. '' = honor the URL default. */
	public static function stream_thumb_fit( $post_id ) {
		$fit   = (string) get_post_meta( (int) $post_id, PKWY_MUX_META_THUMB_FIT, true );
		$valid = array( 'preserve', 'stretch', 'crop', 'smartcrop', 'pad' );
		return in_array( $fit, $valid, true ) ? $fit : '';
	}

	/** True if animated previews are enabled for this stream. */
	public static function stream_thumb_animated( $post_id ) {
		return '1' === (string) get_post_meta( (int) $post_id, PKWY_MUX_META_THUMB_ANIMATED, true );
	}

	/**
	 * Resolve a post_or_slug-style value to a Stream post ID.
	 */
	public static function resolve_post_id( $value ) {

		if ( is_numeric( $value ) ) {
			$id = (int) $value;
			if ( $id > 0 && PKWY_MUX_CPT_STREAM === get_post_type( $id ) ) {
				return $id;
			}
			return 0;
		}

		$value = (string) $value;
		if ( '' === $value ) {
			return 0;
		}
		$page = get_page_by_path( $value, OBJECT, PKWY_MUX_CPT_STREAM );
		if ( $page ) {
			return (int) $page->ID;
		}
		return 0;
	}

	private static function sanitize_aspect_ratio( $value, $media_type ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return 'audio' === $media_type ? '' : '16/9';
		}
		// Accept "16/9", "16:9", "1.777".
		$value = str_replace( ':', '/', $value );
		if ( preg_match( '/^\d+(\.\d+)?(\/\d+(\.\d+)?)?$/', $value ) ) {
			return $value;
		}
		return 'audio' === $media_type ? '' : '16/9';
	}

	private static function placeholder_not_found() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<div class="pkwy-mux-placeholder pkwy-mux-placeholder--missing">' .
			esc_html__( 'PKWY MUX: stream not found.', 'pkwy-mux' ) .
			'</div>';
	}

	private static function placeholder_not_ready( $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return '';
		}
		$status = (string) get_post_meta( $post_id, PKWY_MUX_META_STATUS, true );
		$label  = '' !== $status ? $status : 'no upload';
		return '<div class="pkwy-mux-placeholder pkwy-mux-placeholder--pending">' .
			esc_html( sprintf( /* translators: %s mux status */ __( 'PKWY MUX: stream is not ready (%s).', 'pkwy-mux' ), $label ) ) .
			'</div>';
	}

	public static function enqueue_player_assets() {
		// Plugin::register_public_assets registered these on wp_enqueue_scripts.
		// If we're called late (e.g. from a footer-rendered template), enqueue
		// directly — WP dedupes.
		if ( wp_script_is( 'pkwy-mux-player', 'registered' ) || wp_script_is( 'pkwy-mux-player', 'enqueued' ) ) {
			wp_enqueue_script( 'pkwy-mux-player' );
		}
		if ( wp_script_is( 'pkwy-mux-public', 'registered' ) || wp_script_is( 'pkwy-mux-public', 'enqueued' ) ) {
			wp_enqueue_script( 'pkwy-mux-public' );
		}
		if ( wp_style_is( 'pkwy-mux-player-css', 'registered' ) || wp_style_is( 'pkwy-mux-player-css', 'enqueued' ) ) {
			wp_enqueue_style( 'pkwy-mux-player-css' );
		}
	}
}
