<?php
/**
 * Shortcodes:
 *   [pkwy_mux id="123" display="auto" autoplay="false" muted="false" loop="false"
 *             poster="" aspect_ratio="" primary_color="" accent_color="" captions="true"
 *             play_button_style="play_button" play_button_color="Accent-Color"
 *             border_radius="none" box_shadow="" preview_image="" link_text=""]
 *
 *   [pkwy_mux_playlist id="456" layout="vertical" autoplay="false"]
 *
 * Both `id` attributes accept a post ID or a slug.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shortcode {

	public function hooks() {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function register() {
		add_shortcode( 'pkwy_mux',          array( __CLASS__, 'render_stream' ) );
		add_shortcode( 'pkwy_mux_playlist', array( __CLASS__, 'render_playlist' ) );
	}

	/**
	 * Coerces shortcode_atts truthy/falsy strings to bool.
	 */
	private static function bool( $v ) {
		if ( is_bool( $v ) ) { return $v; }
		$v = strtolower( (string) $v );
		return in_array( $v, array( '1', 'true', 'yes', 'on' ), true );
	}

	public static function render_stream( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'id'                => '',
				'display'           => 'auto',
				'autoplay'          => 'false',
				'muted'             => 'false',
				'loop'              => 'false',
				'poster'            => '',
				'aspect_ratio'      => '',
				'primary_color'     => '',
				'accent_color'      => '',
				'captions'          => 'true',
				'class'             => '',
				'max_resolution'    => '',
				'min_resolution'    => '',
				'play_button_style' => 'play_button',
				'play_button_color' => 'Accent-Color',
				'play_button_size'  => 'default',
				'border_radius'     => 'none',
				'box_shadow'        => '',
				'preview_image'     => '',
				'link_text'         => '',
			),
			$atts,
			'pkwy_mux'
		);

		$id = $atts['id'];
		if ( '' === (string) $id ) {
			return '';
		}

		$render_args = array(
			'display'           => sanitize_key( $atts['display'] ),
			'autoplay'          => self::bool( $atts['autoplay'] ),
			'muted'             => self::bool( $atts['muted'] ),
			'loop'              => self::bool( $atts['loop'] ),
			'poster'            => $atts['poster'],
			'aspect_ratio'      => $atts['aspect_ratio'],
			'primary_color'     => $atts['primary_color'],
			'accent_color'      => $atts['accent_color'],
			'captions'          => self::bool( $atts['captions'] ),
			'class'             => $atts['class'],
			'max_resolution'    => $atts['max_resolution'],
			'min_resolution'    => $atts['min_resolution'],
			'play_button_style' => $atts['play_button_style'],
			'play_button_color' => $atts['play_button_color'],
			'play_button_size'  => $atts['play_button_size'],
			'border_radius'     => $atts['border_radius'],
			'box_shadow'        => $atts['box_shadow'],
			'preview_image'     => $atts['preview_image'],
			'link_text'         => $atts['link_text'],
		);

		return Render::stream( $id, $render_args );
	}

	public static function render_playlist( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'id'           => '',
				'layout'       => 'vertical',  // 'vertical', 'grid', 'carousel'
				'columns'      => '2',
				'autoplay'     => 'false',
				'muted'        => 'false',
				'loop'         => 'false',
				'display'      => 'auto',      // overridden per-row by ACF
				'class'        => '',
				// Carousel-only options.
				'show_arrows'  => 'true',     // prev/next buttons
				'show_dots'    => 'true',     // pagination dots
				'item_min'     => '280',      // min item width in px
			),
			$atts,
			'pkwy_mux_playlist'
		);

		$post_id = (int) $atts['id'];
		if ( $post_id <= 0 ) {
			$page = get_page_by_path( (string) $atts['id'], OBJECT, PKWY_MUX_CPT_STREAM_PLAYLIST );
			if ( $page ) { $post_id = (int) $page->ID; }
		}
		if ( $post_id <= 0 || PKWY_MUX_CPT_STREAM_PLAYLIST !== get_post_type( $post_id ) ) {
			return '';
		}

		$items = self::playlist_items(
			$post_id,
			array(
				'display'  => sanitize_key( $atts['display'] ),
				'autoplay' => self::bool( $atts['autoplay'] ),
				'muted'    => self::bool( $atts['muted'] ),
				'loop'     => self::bool( $atts['loop'] ),
			)
		);
		if ( ! $items && ! self::playlist_rows( $post_id ) ) {
			return '';
		}

		$atts = self::playlist_atts( $atts );
		$html = Extend::call( 'pkwy_mux_render_playlist', array( $post_id, $items, $atts ), array( __CLASS__, 'default_playlist' ) );
		return Extend::filter( 'pkwy_mux_playlist_html', $html, $post_id, $items, $atts );
	}

	/** Layout settings, checked and typed. Safe to run twice. */
	private static function playlist_atts( $atts ) {
		$atts = wp_parse_args( $atts, array(
			'layout'      => 'vertical',
			'columns'     => 2,
			'class'       => '',
			'show_arrows' => true,
			'show_dots'   => true,
			'item_min'    => 280,
		) );
		$atts['layout'] = sanitize_key( $atts['layout'] );
		if ( ! in_array( $atts['layout'], array( 'vertical', 'grid', 'carousel' ), true ) ) {
			$atts['layout'] = 'vertical';
		}
		$atts['columns']     = max( 1, min( 6, (int) $atts['columns'] ) );
		$atts['item_min']    = max( 160, min( 800, (int) $atts['item_min'] ) );
		$atts['show_arrows'] = self::bool( $atts['show_arrows'] );
		$atts['show_dots']   = self::bool( $atts['show_dots'] );
		return $atts;
	}

	/** The playlist's ACF repeater rows. */
	private static function playlist_rows( $playlist_id ) {
		$rows = function_exists( 'get_field' ) ? get_field( 'pkwy_playlist_items', $playlist_id ) : array();
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The streams in a playlist, after the pkwy_mux_playlist_items filter.
	 *
	 * @param array $base Render args for rows that do not set their own.
	 * @return array[] Each: stream_id, title, args (for Render::stream()).
	 */
	public static function playlist_items( $playlist_id, $base = array() ) {
		$base  = wp_parse_args( $base, array( 'display' => 'auto', 'autoplay' => false, 'muted' => false, 'loop' => false ) );
		$items = array();
		foreach ( self::playlist_rows( $playlist_id ) as $row ) {
			$stream_id = isset( $row['stream'] ) ? (int) $row['stream'] : 0;
			if ( $stream_id <= 0 ) { continue; }

			$override = isset( $row['display_override'] ) ? sanitize_key( $row['display_override'] ) : 'inherit';
			$args     = array( 'display' => ( 'inherit' === $override ) ? $base['display'] : $override );
			foreach ( array( 'autoplay', 'muted', 'loop' ) as $key ) {
				$args[ $key ] = isset( $row[ $key ] ) ? (bool) $row[ $key ] : $base[ $key ];
			}
			$items[] = array( 'stream_id' => $stream_id, 'title' => get_the_title( $stream_id ), 'args' => $args );
		}

		return self::complete_items( Extend::filter( 'pkwy_mux_playlist_items', $items, $playlist_id ), $base );
	}

	/** Fill in missing titles and args, and drop anything that is not a stream. */
	private static function complete_items( $items, $base = array() ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['stream_id'] ) || (int) $item['stream_id'] <= 0 ) { continue; }
			$item['stream_id'] = (int) $item['stream_id'];
			$item['title']     = isset( $item['title'] ) ? (string) $item['title'] : get_the_title( $item['stream_id'] );
			$item['args']      = isset( $item['args'] ) && is_array( $item['args'] ) ? array_merge( $base, $item['args'] ) : $base;
			$out[] = $item;
		}
		return $out;
	}

	/** Built-in version of pkwy_mux_render_playlist(). */
	public static function default_playlist( $playlist_id, $items = null, $atts = array() ) {

		$atts = self::playlist_atts( $atts );
		if ( ! is_array( $items ) ) {
			$items = self::playlist_items( $playlist_id );
		}
		$items = self::complete_items( $items );

		$wrapper_classes = array(
			'pkwy-mux-playlist',
			'pkwy-mux-playlist--' . $atts['layout'],
		);
		if ( 'grid' === $atts['layout'] ) {
			$wrapper_classes[] = 'pkwy-mux-playlist--cols-' . $atts['columns'];
		}
		if ( '' !== (string) $atts['class'] ) {
			$wrapper_classes[] = sanitize_html_class( $atts['class'] );
		}

		// Build the items HTML once, it's the same regardless of layout.
		$items_html = '';
		foreach ( $items as $item ) {
			$html = '<li class="pkwy-mux-playlist__item" role="group" aria-roledescription="slide" aria-label="' . esc_attr( sprintf(
				/* translators: %s stream title */
				__( 'Slide: %s', 'pkwy-mux' ),
				$item['title']
			) ) . '">';
			if ( '' !== $item['title'] ) {
				$html .= '<h4 class="pkwy-mux-playlist__title">' . esc_html( $item['title'] ) . '</h4>';
			}
			$html .= Render::stream( $item['stream_id'], $item['args'] );
			$html .= '</li>';
			$items_html .= Extend::filter( 'pkwy_mux_playlist_item_html', $html, $item, $playlist_id );
		}

		if ( 'carousel' === $atts['layout'] ) {
			return self::wrap_carousel(
				$wrapper_classes,
				$items_html,
				count( $items ),
				$atts['item_min'],
				$atts['show_arrows'],
				$atts['show_dots']
			);
		}

		$out  = '<div class="' . esc_attr( implode( ' ', $wrapper_classes ) ) . '" data-cols="' . esc_attr( (string) $atts['columns'] ) . '">';
		$out .= '<ol class="pkwy-mux-playlist__items">' . $items_html . '</ol>';
		$out .= '</div>';
		return $out;
	}

	/**
	 * Wrap a list of <li> items in the carousel scaffolding: scroll-snap
	 * track, optional prev/next buttons, optional pagination dots. Pure CSS
	 * + ~30 lines of JS — no Slick / Swiper / Salient dependencies, so the
	 * carousel works on any theme.
	 */
	private static function wrap_carousel( $wrapper_classes, $items_html, $item_count, $item_min_px, $show_arrows, $show_dots ) {
		$style = 'style="--pkwy-mux-item-min:' . (int) $item_min_px . 'px;"';
		$id    = 'pkwy-mux-carousel-' . wp_generate_uuid4();

		$arrows = '';
		if ( $show_arrows && $item_count > 1 ) {
			$arrows  = '<button type="button" class="pkwy-mux-carousel-btn pkwy-mux-carousel-btn--prev" aria-controls="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Previous slide', 'pkwy-mux' ) . '"><span aria-hidden="true">‹</span></button>';
			$arrows .= '<button type="button" class="pkwy-mux-carousel-btn pkwy-mux-carousel-btn--next" aria-controls="' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Next slide', 'pkwy-mux' ) . '"><span aria-hidden="true">›</span></button>';
		}

		$dots = '';
		if ( $show_dots && $item_count > 1 ) {
			$dots = '<div class="pkwy-mux-carousel-dots" role="tablist" aria-label="' . esc_attr__( 'Slide indicators', 'pkwy-mux' ) . '">';
			for ( $i = 0; $i < $item_count; $i++ ) {
				$dots .= sprintf(
					'<button type="button" class="pkwy-mux-carousel-dot%1$s" role="tab" aria-controls="%2$s" aria-label="%3$s" data-pkwy-mux-dot="%4$d"></button>',
					0 === $i ? ' is-active' : '',
					esc_attr( $id ),
					esc_attr( sprintf( /* translators: %d slide number */ __( 'Go to slide %d', 'pkwy-mux' ), $i + 1 ) ),
					(int) $i
				);
			}
			$dots .= '</div>';
		}

		// Ensure the carousel JS is enqueued. Registered globally; only paid
		// for on pages that actually emit a carousel.
		wp_enqueue_style( 'pkwy-mux-player-css' );
		wp_enqueue_script( 'pkwy-mux-public' );

		$out  = '<div class="' . esc_attr( implode( ' ', $wrapper_classes ) ) . '" ' . $style . ' data-pkwy-mux-carousel="1" data-pkwy-mux-count="' . (int) $item_count . '">';
		$out .= '<div class="pkwy-mux-carousel-viewport">';
		$out .= '<ol class="pkwy-mux-playlist__items pkwy-mux-carousel-track" id="' . esc_attr( $id ) . '" role="region" aria-roledescription="carousel" aria-label="' . esc_attr__( 'Stream playlist', 'pkwy-mux' ) . '" tabindex="0">' . $items_html . '</ol>';
		$out .= '</div>';
		$out .= $arrows;
		$out .= $dots;
		$out .= '</div>';
		return $out;
	}
}
