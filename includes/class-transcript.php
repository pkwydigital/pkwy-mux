<?php
/**
 * Stream Transcript — accessible expand/collapse renderer.
 *
 * Surfaces the per-stream `pkwy_stream_transcript` ACF field on any page via
 * a small "View transcript for {title} ({duration})" link that expands an
 * inline region. Required for WCAG 1.2.1 ("provide an alternative for
 * time-based media") on the audio tour use case.
 *
 * Two surfaces, same render path:
 *   - Shortcode `[pkwy_mux_transcript id="123"]`
 *   - WPBakery element "PKWY MUX Transcript" (Media category)
 *
 * The element uses `'base' => 'pkwy_mux_transcript'` so WPBakery routes its
 * params straight to the shortcode handler — same pattern the existing
 * pkwy_mux VC element uses.
 *
 * Toggle UI: custom `<button aria-expanded>` + hidden `<div role="region">`,
 * NOT native `<details>`. Reason: we want a "Close transcript" link inside
 * the expanded region (so users don't have to scroll back up to a summary
 * to collapse), and `<details>` doesn't support an internal close
 * affordance.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Transcript {

	const META_KEY = 'pkwy_stream_transcript';

	/** Per-request counter for unique DOM IDs. */
	private static $instance_counter = 0;

	public function hooks() {
		add_action( 'init',            array( $this, 'register_shortcode' ) );
		add_action( 'vc_before_init',  array( $this, 'register_vc_element' ) );
	}

	// -------------------------------------------------------------------------
	// Shortcode.
	// -------------------------------------------------------------------------

	public function register_shortcode() {
		add_shortcode( 'pkwy_mux_transcript', array( __CLASS__, 'render_shortcode' ) );
	}

	public static function render_shortcode( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'id'        => '',
				'link_text' => '',
				'class'     => '',
				'style'     => 'link',  // 'link' | 'chrome'
			),
			$atts,
			'pkwy_mux_transcript'
		);

		$post_id = Render::resolve_post_id( $atts['id'] );
		if ( ! $post_id ) {
			return self::editor_only_notice( __( 'PKWY MUX Transcript: stream not found.', 'pkwy-mux' ) );
		}

		return self::render(
			$post_id,
			array(
				'link_text' => (string) $atts['link_text'],
				'class'     => (string) $atts['class'],
				'style'     => (string) $atts['style'],
			)
		);
	}

	// -------------------------------------------------------------------------
	// WPBakery element.
	// -------------------------------------------------------------------------

	public function register_vc_element() {
		if ( ! function_exists( 'vc_map' ) ) {
			return;
		}
		vc_map(
			array(
				'name'        => __( 'PKWY MUX Transcript', 'pkwy-mux' ),
				'base'        => 'pkwy_mux_transcript',
				'category'    => 'Media',
				'description' => __( 'Display a "View transcript" link that expands the audio script for a Stream.', 'pkwy-mux' ),
				'icon'        => 'icon-wpb-application-list',
				'params'      => array(
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Stream', 'pkwy-mux' ),
						'param_name'  => 'id',
						'value'       => self::flip_choices( Background_Video::stream_choices() ),
						'description' => __( 'Streams without a transcript filled in will silently render nothing on the front-end (logged-in editors see a placeholder note).', 'pkwy-mux' ),
						'admin_label' => true,
					),
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Visual style', 'pkwy-mux' ),
						'param_name'  => 'style',
						'value'       => array(
							__( 'Text link (default — body copy with a caret)', 'pkwy-mux' ) => 'link',
							__( 'Chrome button (CC-style pill button — pairs with audio players)', 'pkwy-mux' ) => 'chrome',
						),
						'std'         => 'link',
						'description' => __( 'The chrome-button style is designed to sit directly under an audio player and look like part of the player\'s controls.', 'pkwy-mux' ),
					),
					array(
						'type'        => 'textfield',
						'heading'     => __( 'Custom link text (optional)', 'pkwy-mux' ),
						'param_name'  => 'link_text',
						'description' => __( 'Override the link copy. For "Text link" style this becomes the visible link text. For "Chrome button" style this becomes the aria-label only — the visible button always reads "Transcript". Leave blank to use the auto-generated default.', 'pkwy-mux' ),
					),
					array(
						'type'        => 'textfield',
						'heading'     => __( 'Extra CSS class', 'pkwy-mux' ),
						'param_name'  => 'class',
						'description' => __( 'Optional. Added to the outer wrapper.', 'pkwy-mux' ),
					),
				),
			)
		);
	}

	/**
	 * Background_Video::stream_choices() returns [id => "Title (status)"].
	 * WPBakery dropdown wants ["Title (status)" => id]. Flip it.
	 */
	private static function flip_choices( $choices ) {
		$out = array( __( '— Select a stream —', 'pkwy-mux' ) => '' );
		foreach ( $choices as $sid => $label ) {
			$out[ (string) $label ] = (string) (int) $sid;
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Render.
	// -------------------------------------------------------------------------

	/**
	 * Render the toggle + transcript region for a stream.
	 *
	 * @param int   $post_id Stream post ID.
	 * @param array $args    See default_args().
	 * @return string
	 */
	public static function render( $post_id, $args = array() ) {

		$post_id = (int) $post_id;
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $post_id ) ) {
			return self::editor_only_notice( __( 'PKWY MUX Transcript: not a Stream post.', 'pkwy-mux' ) );
		}

		$transcript = self::get_transcript_html( $post_id );
		if ( '' === $transcript ) {
			return self::editor_only_notice(
				/* translators: %s stream title */
				sprintf( __( 'No transcript set for "%s" — edit the Stream to add one.', 'pkwy-mux' ), get_the_title( $post_id ) )
			);
		}

		$defaults = self::default_args();
		$args     = wp_parse_args( $args, $defaults );
		$args     = wp_parse_args( Extend::filter( 'pkwy_mux_transcript_args', $args, $post_id ), $defaults );

		$html = Extend::call( 'pkwy_mux_render_transcript', array( $post_id, $transcript, $args ), array( __CLASS__, 'default_html' ) );
		return Extend::filter( 'pkwy_mux_transcript_html', $html, $post_id, $args );
	}

	private static function default_args() {
		$settings = Plugin::settings();
		return array(
			'link_text'   => '',      // '' = built from the title and duration
			'class'       => '',
			'style'       => 'link',  // 'link' | 'chrome'
			'show_title'  => '0' !== (string) $settings['show_transcript_title'],
			'heading'     => '',      // '' = "Transcript: <title>"
			'heading_tag' => 'h3',    // h2 to h6
			'close_text'  => __( 'Close transcript', 'pkwy-mux' ),
		);
	}

	/** Built-in version of pkwy_mux_render_transcript(). */
	public static function default_html( $post_id, $transcript = null, $args = array() ) {

		$post_id = (int) $post_id;
		$args    = wp_parse_args( $args, self::default_args() );
		if ( null === $transcript ) {
			$transcript = self::get_transcript_html( $post_id );
		}

		$style = ( 'chrome' === $args['style'] ) ? 'chrome' : 'link';

		$title    = get_the_title( $post_id );
		$duration = (float) get_post_meta( $post_id, PKWY_MUX_META_DURATION, true );

		// Build the link copy. Custom override wins; otherwise auto-decorate
		// with the title + duration when available. In chrome style the
		// "label" lives only in aria-label — the visible button text is
		// always "Transcript".
		if ( '' !== (string) $args['link_text'] ) {
			$link_label = (string) $args['link_text'];
		} else {
			$link_label = self::default_link_label( $title, $duration );
		}

		// Per-request counter ensures unique DOM IDs even when two transcripts
		// of the same stream are emitted on the same page.
		self::$instance_counter++;
		$panel_id = 'pkwy-mux-transcript-' . $post_id . '-' . self::$instance_counter;

		$wrapper_classes = array( 'pkwy-mux-transcript-wrap', 'pkwy-mux-transcript-wrap--' . $style );
		if ( '' !== (string) $args['class'] ) {
			$wrapper_classes[] = sanitize_html_class( $args['class'] );
		}

		// `aria-label` on the panel — uses the title plainly so SR users
		// know what they entered. esc_attr handles quoting.
		$panel_label = '' !== (string) $args['heading'] ? (string) $args['heading'] : sprintf(
			/* translators: %s stream title */
			__( 'Transcript: %s', 'pkwy-mux' ),
			$title
		);

		$out  = '<div class="' . esc_attr( implode( ' ', $wrapper_classes ) ) . '" data-pkwy-mux-transcript-id="' . (int) $post_id . '">';

		// Opener button — two visual styles.
		if ( 'chrome' === $style ) {
			$out .= sprintf(
				'<button type="button" class="pkwy-mux-transcript-toggle pkwy-mux-transcript-toggle--chrome" aria-expanded="false" aria-controls="%1$s" aria-label="%2$s" data-pkwy-mux-transcript-opener>'
					// Inline CC SVG icon — sized to read as part of the
					// player's chrome button family. Uses currentColor so
					// it inherits hover/expanded color shifts.
					. '<svg class="pkwy-mux-transcript-cc-icon" viewBox="0 0 24 16" aria-hidden="true">'
						. '<rect x="1" y="1" width="22" height="14" rx="2" stroke="currentColor" fill="none" stroke-width="1.5"/>'
						. '<text x="12" y="11.5" text-anchor="middle" font-family="Arial, sans-serif" font-size="9" font-weight="700" fill="currentColor">CC</text>'
					. '</svg>'
					. '<span class="pkwy-mux-transcript-chrome-label">%3$s</span>'
				. '</button>',
				esc_attr( $panel_id ),
				esc_attr( $link_label ),
				esc_html__( 'Transcript', 'pkwy-mux' )
			);
		} else {
			$out .= sprintf(
				'<button type="button" class="pkwy-mux-transcript-toggle" aria-expanded="false" aria-controls="%1$s" data-pkwy-mux-transcript-opener>'
					. '<span class="pkwy-mux-transcript-icon" aria-hidden="true"></span>'
					. '<span class="pkwy-mux-transcript-label">%2$s</span>'
					. '</button>',
				esc_attr( $panel_id ),
				esc_html( $link_label )
			);
		}

		// Hidden region with transcript + close button.
		$out .= sprintf(
			'<div id="%1$s" class="pkwy-mux-transcript" role="region" aria-label="%2$s" hidden>',
			esc_attr( $panel_id ),
			esc_attr( $panel_label )
		);
		// The region's aria-label carries the same text, so hiding the visible
		// heading does not leave the region unnamed.
		if ( $args['show_title'] ) {
			$tag  = in_array( $args['heading_tag'], array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $args['heading_tag'] : 'h3';
			$out .= '<' . $tag . ' class="pkwy-mux-transcript-title">' . esc_html( $panel_label ) . '</' . $tag . '>';
		}
		$out .= '<div class="pkwy-mux-transcript-body">' . $transcript . '</div>';
		$out .= sprintf(
			'<button type="button" class="pkwy-mux-transcript-close" aria-controls="%1$s" data-pkwy-mux-transcript-closer>%2$s</button>',
			esc_attr( $panel_id ),
			esc_html( $args['close_text'] )
		);
		$out .= '</div>';

		$out .= '</div>';

		return $out;
	}

	// -------------------------------------------------------------------------
	// Helpers.
	// -------------------------------------------------------------------------

	/**
	 * Read + sanitize the transcript HTML. Returns '' for empty / whitespace
	 * / "<p></p>" placeholder states (TinyMCE saves an empty paragraph when
	 * the user opens the editor and saves without typing).
	 */
	public static function get_transcript_html( $post_id ) {
		$raw = (string) get_post_meta( (int) $post_id, self::META_KEY, true );
		if ( '' === $raw ) {
			return '';
		}
		$clean = wp_kses_post( $raw );
		// Detect "empty in spirit" — strip tags + whitespace + nbsp; bail if nothing left.
		$plain = trim( str_replace( "\xc2\xa0", ' ', wp_strip_all_tags( $clean ) ) );
		if ( '' === $plain ) {
			return '';
		}
		// Run through wpautop so editors who entered plain paragraphs without
		// HTML get reasonable formatting. wpautop is idempotent for
		// already-wrapped paragraphs.
		return wpautop( $clean );
	}

	/**
	 * Build the default decorated link label.
	 *
	 *   "View transcript for "Welcome" (3:33)"  — when duration > 0
	 *   "View transcript for "Welcome""        — when duration is missing
	 */
	private static function default_link_label( $title, $duration ) {
		$dur_fmt = '';
		if ( $duration > 0 ) {
			$mins    = floor( $duration / 60 );
			$secs    = (int) ( $duration - ( $mins * 60 ) );
			$dur_fmt = sprintf( ' (%d:%02d)', $mins, $secs );
		}
		// Curly quotes so the label looks typographically correct.
		return sprintf(
			/* translators: 1: stream title, 2: optional " (M:SS)" duration */
			__( 'View transcript for &ldquo;%1$s&rdquo;%2$s', 'pkwy-mux' ),
			$title,
			$dur_fmt
		);
	}

	/**
	 * Render an italicized note that's visible only to logged-in editors
	 * with edit_post on the stream. Visitors see an empty string.
	 */
	private static function editor_only_notice( $message ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<em class="pkwy-mux-transcript-empty">(' . esc_html( $message ) . ')</em>';
	}
}
