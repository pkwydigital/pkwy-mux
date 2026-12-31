<?php
/**
 * Global override of `nectar_portfolio_video_popup_link()`.
 *
 * Salient declares this function under `if ( ! function_exists() )` in
 * salient-portfolio/includes/frontend/helpers.php, so we win the race by
 * declaring it first (we load alphabetically before salient-portfolio).
 *
 * If the portfolio post has `_pkwy_mux_portfolio_stream` set, render via our
 * lightbox path. Otherwise reproduce Salient's original logic for YouTube /
 * Vimeo / MP4 so non-MUX portfolios keep working unchanged.
 *
 * NOTE: this file lives outside of the PKWY_MUX namespace on purpose — the
 * function it defines must land in the global PHP scope.
 *
 * @package PKWY_MUX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'nectar_portfolio_video_popup_link' ) ) {

	function nectar_portfolio_video_popup_link( $post, $project_style, $video_embed, $video_m4v ) {

		// Branch 1 — MUX Stream selected on this portfolio post.
		if ( is_object( $post ) && isset( $post->ID ) ) {
			$stream_id = (int) get_post_meta( $post->ID, '_pkwy_mux_portfolio_stream', true );
			if ( $stream_id > 0 && \PKWY_MUX_CPT_STREAM === get_post_type( $stream_id ) ) {
				$playback = (string) get_post_meta( $stream_id, \PKWY_MUX_META_PLAYBACK_ID, true );
				if ( '' !== $playback ) {
					$render_args = array(
						'display'           => 'salient_lightbox',
						'play_button_style' => '1' === (string) $project_style ? 'play_button_with_text' : 'play_button',
						'link_text'         => '1' === (string) $project_style ? esc_html__( 'Watch Video', 'pkwy-mux' ) : '',
						'class'             => 'pkwy-mux-portfolio-popup',
					);
					$markup = \PKWY_MUX\Render::stream( $stream_id, $render_args );
					if ( '' !== $markup ) {
						return \PKWY_MUX\Extend::filter( 'pkwy_mux_portfolio_popup_html', $markup, $stream_id, $post, (string) $project_style );
					}
				}
				// Stream found but not playable yet — fall through to Salient's
				// original behavior so the portfolio item isn't broken in the
				// gap between upload and processing.
			}
		}

		// Branch 2 — Salient's original implementation (faithful copy from
		// salient-portfolio's helpers.php). Kept here so non-MUX portfolios
		// continue to work whether or not Salient's helpers.php has loaded.
		global $nectar_options;

		$project_video_src  = null;
		$project_video_link = null;
		$video_markup       = null;
		$using_fancybox     = ( defined( 'NECTAR_THEME_NAME' ) && isset( $nectar_options['lightbox_script'] ) && 'fancybox' === $nectar_options['lightbox_script'] );

		if ( $video_embed ) {

			$project_video_src = $video_embed;

			if ( preg_match( '%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i', $project_video_src, $video_match ) ) {

				$query_args = '';

				if ( false !== strpos( $project_video_src, '<iframe' ) && true === $using_fancybox ) {
					if ( preg_match( '/src="([^"]+)"/', $project_video_src, $iframe_src_match ) ) {
						$iframe_src        = $iframe_src_match[1];
						$parsed_iframe_src = wp_parse_url( $iframe_src );
						if ( isset( $parsed_iframe_src['query'] ) && null !== $parsed_iframe_src['query'] ) {
							$query_args = '&' . $parsed_iframe_src['query'];
						}
					}
				}

				$project_video_link = 'https://www.youtube.com/watch?v=' . $video_match[1] . $query_args;

			} elseif ( preg_match( '/player\.vimeo\.com\/video\/([0-9]*)/', $project_video_src, $video_match ) ) {

				$project_video_link = 'https://vimeo.com/' . $video_match[1] . '?iframe=true';

			} elseif ( preg_match( '/(https?:\/\/)?(www\.)?(player\.)?vimeo\.com\/([a-z]*\/)*([0-9]{6,11})[?]?.*/', $project_video_src, $video_match ) ) {

				$project_video_link = 'https://vimeo.com/' . $video_match[5] . '?iframe=true';

			}

		} elseif ( $video_m4v ) {

			$project_video_src  = $video_m4v;
			$project_video_link = '#video-popup-' . $post->ID;

			$video_output = '[video preload="none" ';
			if ( ! empty( $video_m4v ) ) {
				$video_output .= 'mp4="' . esc_url( $video_m4v ) . '" ';
			}
			$video_output .= ']';

			$video_markup = '<div id="video-popup-' . (int) $post->ID . '" class="mfp-figure mfp-with-anim mfp-iframe-scaler"><div class="video">' . do_shortcode( $video_output ) . '</div></div>';

			if ( ! empty( $video_m4v ) && true === $using_fancybox ) {
				$project_video_link = $video_m4v;
				$video_markup       = null;
			}
		}

		$popup_link_text = ( '1' === (string) $project_style ) ? esc_html__( 'Watch Video', 'salient-portfolio' ) : '';

		return $video_markup . '<a href="' . esc_url( $project_video_link ) . '" class="pretty_photo default-link" >' . $popup_link_text . '</a>';
	}
}
