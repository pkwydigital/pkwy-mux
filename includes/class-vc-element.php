<?php
/**
 * WPBakery (Salient's bundled js_composer) element: pkwy_mux_stream.
 *
 * Lands in the existing "Media" category — same group as Salient's own
 * Video Lightbox and Self-Hosted Player — so editors find it where they
 * already look.
 *
 * For the lightbox display mode we deliberately mimic Salient's
 * `nectar_video_lightbox` parameter set so the controls feel familiar.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VC_Element {

	public function hooks() {
		// vc_before_init fires when WPBakery has loaded; if it isn't installed,
		// nothing happens.
		add_action( 'vc_before_init', array( $this, 'register' ) );
	}

	/**
	 * Build a "label => value" choices array for the Stream dropdown.
	 *
	 * Salient's own video VC elements use dropdowns (not autocomplete) and
	 * the WPBakery dropdown param renders as a real native <select>, which
	 * doesn't depend on jQuery UI / AJAX wiring to be clickable.
	 *
	 * Cached for the request to avoid duplicate queries when the same param
	 * spec is referenced by VC's edit form rendering pipeline.
	 */
	public static function stream_choices() {
		static $cache = null;
		if ( null !== $cache ) { return $cache; }

		$choices = array(
			__( '— Select a Stream —', 'pkwy-mux' ) => '',
		);

		// The full list is only ever displayed inside the page-builder edit
		// UI. vc_before_init fires on regular front-end requests too, so
		// without this gate every visit pays for a stream query it never
		// shows. The placeholder-only list keeps the param registered with
		// the same '' default for shortcode parsing.
		if ( ! Plugin::is_editor_context() ) {
			$cache = $choices;
			return $cache;
		}

		$q = new \WP_Query( array(
			'post_type'      => PKWY_MUX_CPT_STREAM,
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		) );
		foreach ( $q->posts as $p ) {
			$status = get_post_meta( $p->ID, PKWY_MUX_META_STATUS, true );
			$mtype  = get_post_meta( $p->ID, PKWY_MUX_META_MEDIA_TYPE, true );
			$tag    = '';
			if ( 'audio' === $mtype ) { $tag .= ' [audio]'; }
			if ( '' !== $status && 'ready' !== $status ) { $tag .= ' (' . $status . ')'; }
			$label = $p->post_title . ' #' . $p->ID . $tag;
			$choices[ $label ] = (string) $p->ID;
		}

		$cache = $choices;
		return $cache;
	}

	public function register() {
		if ( ! function_exists( 'vc_map' ) ) {
			return;
		}

		$el_color_list = array(
			'Accent Color'  => 'Accent-Color',
			'Extra Color 1' => 'Extra-Color-1',
			'Extra Color 2' => 'Extra-Color-2',
			'Extra Color 3' => 'Extra-Color-3',
		);
		// Pick up Salient's own custom theme colors if available.
		if ( has_filter( 'nectar_additional_theme_colors' ) ) {
			$custom = apply_filters( 'nectar_additional_theme_colors', array() );
			if ( is_array( $custom ) ) {
				$el_color_list = array_merge( $el_color_list, $custom );
			}
		}

		vc_map(
			array(
				'name'        => __( 'PKWY MUX Stream', 'pkwy-mux' ),
				'base'        => 'pkwy_mux',
				'category'    => 'Media',
				'description' => __( 'Embed a MUX-hosted stream (video or audio).', 'pkwy-mux' ),
				'icon'        => 'icon-wpb-video-lightbox',
				'params'      => array(

					// --- Stream picker -----------------------------------------------
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Stream', 'pkwy-mux' ),
						'param_name'  => 'id',
						'admin_label' => true,
						'description' => __( 'Pick a Stream. Add more under Streams → Add New.', 'pkwy-mux' ),
						'value'       => self::stream_choices(),
						'save_always' => true,
					),

					// --- Display mode ------------------------------------------------
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Display', 'pkwy-mux' ),
						'param_name'  => 'display',
						'admin_label' => true,
						'value'       => array(
							__( 'Auto (match stream type)', 'pkwy-mux' ) => 'auto',
							__( 'Video player', 'pkwy-mux' )             => 'video',
							__( 'Audio player', 'pkwy-mux' )             => 'audio',
							__( 'Salient Lightbox Trigger', 'pkwy-mux' ) => 'salient_lightbox',
							__( 'Inline (Self-Hosted style)', 'pkwy-mux' )=> 'inline_self_hosted',
						),
						'std'         => 'auto',
						'save_always' => true,
					),

					// --- Lightbox-only params (mirror nectar_video_lightbox) ---------
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Play Button Style', 'pkwy-mux' ),
						'param_name' => 'play_button_style',
						'value'      => array(
							__( 'Play Button', 'pkwy-mux' )                       => 'play_button',
							__( 'Play Button With Text', 'pkwy-mux' )             => 'play_button_with_text',
							__( 'Play Button With Image', 'pkwy-mux' )            => 'play_button_2',
							__( 'Play Button With Image — Mouse Follow', 'pkwy-mux' ) => 'play_button_mouse_follow',
							__( 'Nectar Button', 'pkwy-mux' )                     => 'nectar-button',
						),
						'std'        => 'play_button',
						'dependency' => array( 'element' => 'display', 'value' => array( 'salient_lightbox' ) ),
						'save_always'=> true,
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Play Button Color', 'pkwy-mux' ),
						'param_name' => 'play_button_color',
						'value'      => $el_color_list,
						'std'        => 'Accent-Color',
						'dependency' => array( 'element' => 'display', 'value' => array( 'salient_lightbox' ) ),
						'save_always'=> true,
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Play Button Size', 'pkwy-mux' ),
						'param_name' => 'play_button_size',
						'value'      => array(
							__( 'Default', 'pkwy-mux' ) => 'default',
							__( 'Larger', 'pkwy-mux' )  => 'larger',
						),
						'std'        => 'default',
						'dependency' => array( 'element' => 'display', 'value' => array( 'salient_lightbox' ) ),
						'save_always'=> true,
					),
					array(
						'type'       => 'fws_image',
						'heading'    => __( 'Preview Image', 'pkwy-mux' ),
						'param_name' => 'preview_image',
						'description'=> __( 'Used by the Image and Mouse-Follow play-button styles. Defaults to the Stream\'s featured image or MUX-generated thumbnail.', 'pkwy-mux' ),
						'dependency' => array( 'element' => 'play_button_style', 'value' => array( 'play_button_2', 'play_button_mouse_follow' ) ),
					),
					array(
						'type'       => 'textfield',
						'heading'    => __( 'Link Text', 'pkwy-mux' ),
						'param_name' => 'link_text',
						'dependency' => array( 'element' => 'play_button_style', 'value' => array( 'play_button_with_text', 'nectar-button' ) ),
					),

					// --- Common appearance -------------------------------------------
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Aspect Ratio', 'pkwy-mux' ),
						'param_name' => 'aspect_ratio',
						'value'      => array(
							__( 'Auto', 'pkwy-mux' ) => '',
							'16:9'                   => '16/9',
							'9:16'                   => '9/16',
							'4:3'                    => '4/3',
							'1:1'                    => '1/1',
						),
						'dependency' => array( 'element' => 'display', 'value' => array( 'auto', 'video', 'inline_self_hosted' ) ),
						'save_always'=> true,
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Border Radius', 'pkwy-mux' ),
						'param_name' => 'border_radius',
						'value'      => array(
							'0px'  => 'none',
							'3px'  => '3px',
							'5px'  => '5px',
							'10px' => '10px',
							'15px' => '15px',
							'20px' => '20px',
						),
						'std'        => 'none',
						'save_always'=> true,
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Box Shadow', 'pkwy-mux' ),
						'param_name' => 'box_shadow',
						'value'      => array(
							__( 'None', 'pkwy-mux' )            => '',
							__( 'Small Depth', 'pkwy-mux' )     => 'small_depth',
							__( 'Medium Depth', 'pkwy-mux' )    => 'medium_depth',
							__( 'Large Depth', 'pkwy-mux' )     => 'large_depth',
							__( 'Very Large Depth', 'pkwy-mux' )=> 'x_large_depth',
						),
						'save_always'=> true,
					),
					// --- Resolution constraints ---------------------------------
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Maximum resolution', 'pkwy-mux' ),
						'param_name' => 'max_resolution',
						'value'      => array(
							__( 'Auto (Mux picks)', 'pkwy-mux' ) => '',
							'270p'  => '270p',
							'360p'  => '360p',
							'480p'  => '480p',
							'540p'  => '540p',
							'720p'  => '720p',
							'1080p' => '1080p',
							'1440p (2K)' => '1440p',
							'2160p (4K)' => '2160p',
						),
						'description'=> __( 'Cap the highest rendition served. Lower = less bandwidth.', 'pkwy-mux' ),
						'dependency' => array( 'element' => 'display', 'value' => array( 'auto', 'video', 'audio', 'salient_lightbox', 'inline_self_hosted' ) ),
						'save_always'=> true,
					),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Minimum resolution', 'pkwy-mux' ),
						'param_name' => 'min_resolution',
						'value'      => array(
							__( 'Auto (Mux picks)', 'pkwy-mux' ) => '',
							'270p'  => '270p',
							'360p'  => '360p',
							'480p'  => '480p',
							'540p'  => '540p',
							'720p'  => '720p',
							'1080p' => '1080p',
						),
						'description'=> __( 'Floor the rendition ladder — useful when content has small text or detail you don\'t want pixelated.', 'pkwy-mux' ),
						'dependency' => array( 'element' => 'display', 'value' => array( 'auto', 'video', 'salient_lightbox', 'inline_self_hosted' ) ),
						'save_always'=> true,
					),
					array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Player Primary Color', 'pkwy-mux' ),
						'param_name' => 'primary_color',
						'description'=> __( 'Optional. Maps to mux-player --media-primary-color. Leave blank to inherit.', 'pkwy-mux' ),
						'dependency' => array( 'element' => 'display', 'value' => array( 'auto', 'video', 'audio', 'inline_self_hosted' ) ),
					),
					array(
						'type'       => 'colorpicker',
						'heading'    => __( 'Player Accent Color', 'pkwy-mux' ),
						'param_name' => 'accent_color',
						'dependency' => array( 'element' => 'display', 'value' => array( 'auto', 'video', 'audio', 'inline_self_hosted' ) ),
					),

					// --- Behavior ----------------------------------------------------
					array(
						'type'       => 'checkbox',
						'heading'    => __( 'Autoplay', 'pkwy-mux' ),
						'param_name' => 'autoplay',
						'edit_field_class' => 'vc_col-xs-12 salient-fancy-checkbox',
						'value'      => array( __( 'Yes', 'pkwy-mux' ) => 'true' ),
						'description'=> __( 'Forces muted (browsers block autoplay with sound).', 'pkwy-mux' ),
					),
					array(
						'type'       => 'checkbox',
						'heading'    => __( 'Muted', 'pkwy-mux' ),
						'param_name' => 'muted',
						'edit_field_class' => 'vc_col-xs-12 salient-fancy-checkbox',
						'value'      => array( __( 'Yes', 'pkwy-mux' ) => 'true' ),
					),
					array(
						'type'       => 'checkbox',
						'heading'    => __( 'Loop', 'pkwy-mux' ),
						'param_name' => 'loop',
						'edit_field_class' => 'vc_col-xs-12 salient-fancy-checkbox',
						'value'      => array( __( 'Yes', 'pkwy-mux' ) => 'true' ),
					),
					array(
						'type'       => 'checkbox',
						'heading'    => __( 'Show captions toggle', 'pkwy-mux' ),
						'param_name' => 'captions',
						'edit_field_class' => 'vc_col-xs-12 salient-fancy-checkbox',
						'value'      => array( __( 'Yes', 'pkwy-mux' ) => 'true' ),
						'std'        => 'true',
					),
					array(
						'type'       => 'textfield',
						'heading'    => __( 'Extra CSS class', 'pkwy-mux' ),
						'param_name' => 'class',
					),
				),
			)
		);
	}
}

