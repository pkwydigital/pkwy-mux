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

		// ACF repeater rows.
		$rows = function_exists( 'get_field' ) ? get_field( 'pkwy_playlist_items', $post_id ) : array();
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return '';
		}

		$layout  = sanitize_key( $atts['layout'] );
		if ( ! in_array( $layout, array( 'vertical', 'grid', 'carousel' ), true ) ) {
			$layout = 'vertical';
		}
		$columns  = max( 1, min( 6, (int) $atts['columns'] ) );
		$item_min = max( 160, min( 800, (int) $atts['item_min'] ) );

		$wrapper_classes = array(
			'pkwy-mux-playlist',
			'pkwy-mux-playlist--' . $layout,
		);
		if ( 'grid' === $layout ) {
			$wrapper_classes[] = 'pkwy-mux-playlist--cols-' . $columns;
		}
		if ( '' !== (string) $atts['class'] ) {
			$wrapper_classes[] = sanitize_html_class( $atts['class'] );
		}

		$base_args = array(
			'autoplay' => self::bool( $atts['autoplay'] ),
			'muted'    => self::bool( $atts['muted'] ),
			'loop'     => self::bool( $atts['loop'] ),
		);
		$base_display = sanitize_key( $atts['display'] );

		// Build the items HTML once — it's the same regardless of layout.
		$items_html = '';
		$item_count = 0;
		foreach ( $rows as $row ) {
			$stream_id = isset( $row['stream'] ) ? (int) $row['stream'] : 0;
			if ( $stream_id <= 0 ) { continue; }

			$override = isset( $row['display_override'] ) ? sanitize_key( $row['display_override'] ) : 'inherit';
			$display  = ( 'inherit' === $override ) ? $base_display : $override;

			$item_args = array_merge(
				$base_args,
				array(
					'display'  => $display,
					'autoplay' => isset( $row['autoplay'] ) ? (bool) $row['autoplay'] : $base_args['autoplay'],
					'muted'    => isset( $row['muted'] )    ? (bool) $row['muted']    : $base_args['muted'],
					'loop'     => isset( $row['loop'] )     ? (bool) $row['loop']     : $base_args['loop'],
				)
			);

			$title = get_the_title( $stream_id );

			$items_html .= '<li class="pkwy-mux-playlist__item" role="group" aria-roledescription="slide" aria-label="' . esc_attr( sprintf(
				/* translators: %s stream title */
				__( 'Slide: %s', 'pkwy-mux' ),
				$title
			) ) . '">';
			if ( '' !== $title ) {
				$items_html .= '<h4 class="pkwy-mux-playlist__title">' . esc_html( $title ) . '</h4>';
			}
			$items_html .= Render::stream( $stream_id, $item_args );
			$items_html .= '</li>';
			$item_count++;
		}

		if ( 'carousel' === $layout ) {
			return self::wrap_carousel(
				$wrapper_classes,
				$items_html,
				$item_count,
				$item_min,
				self::bool( $atts['show_arrows'] ),
				self::bool( $atts['show_dots'] )
			);
		}

		$out  = '<div class="' . esc_attr( implode( ' ', $wrapper_classes ) ) . '" data-cols="' . esc_attr( (string) $columns ) . '">';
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
