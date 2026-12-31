<?php
/**
 * WPBakery extensions: random-pool background-video picker.
 *
 * Adds a "MUX Stream Background — Random Pool" multiselect param to vc_row
 * and full_width_section, alongside pkwy-mux's existing single-stream picker.
 * When the pool is set, we:
 *
 *   1. Blank out `pkwy_mux_stream` via shortcode_atts so pkwy-mux's render
 *      path becomes a no-op for that row (defensive — even if an editor
 *      sets both fields, the pool wins).
 *   2. Inject our own `<video class="nectar-video-bg" data-pkwy-mux-randomizer-pool='[...]'>`
 *      element on do_shortcode_tag at priority 11 (after pkwy-mux's 10).
 *      The element has NO data-pkwy-mux-playback attribute yet — that's
 *      set client-side by randomizer.js after the dice roll.
 *
 * Once the playback attribute is populated, randomizer.js dispatches a
 * `pkwy-mux:rescan` event, which pkwy-mux's existing player.js listens for.
 * pkwy-mux's attachHls() then runs and attaches HLS.js to our video element
 * as if it had been there all along. No CSS, no HLS plumbing in this plugin.
 *
 * @package PKWY_MUX_RAND
 */

namespace PKWY_MUX_RAND;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VC_Extensions {

	const PARAM_NAME = 'pkwy_mux_stream_pool';

	public function hooks() {

		// Register our custom WPBakery param type. Has to land before
		// vc_add_param() runs (so the type is known when vc_row's params
		// are validated). vc_after_setup_admin runs early enough.
		add_action( 'vc_after_setup_admin', array( $this, 'register_param_type' ) );
		// Some bundled WPBakery distributions don't fire vc_after_setup_admin
		// reliably — fall back to plain admin_init for that path.
		add_action( 'admin_init', array( $this, 'register_param_type' ) );

		// vc_before_init priority 999 — same priority pkwy-mux uses for its
		// vc_add_param calls. We want to register at the same lean-load
		// moment so vc_row's params list is force-loaded once, not twice.
		add_action( 'vc_before_init', array( $this, 'add_params' ), 999 );

		// Blank pkwy-mux's single picker when our pool is set. Hooked on
		// shortcode_atts_{tag} so pkwy-mux's `do_shortcode_tag` sees an empty
		// `pkwy_mux_stream` and skips its injection. Priority 10 is fine —
		// shortcode_atts only has one filter chain per tag and we just need
		// to land before pkwy-mux's `do_shortcode_tag` filter runs.
		add_filter( 'shortcode_atts_vc_row',             array( $this, 'override_single_picker' ), 10, 3 );
		add_filter( 'shortcode_atts_full_width_section', array( $this, 'override_single_picker' ), 10, 3 );

		// Inject our pool video. Priority 11 = after pkwy-mux's 10, so we
		// know its (no-op) pass has finished. Saves us from recursive filter
		// surprises.
		add_filter( 'do_shortcode_tag', array( $this, 'inject_pool' ), 11, 4 );
	}

	// -------------------------------------------------------------------------
	// Custom WPBakery param type: pkwy_mux_multiselect.
	//
	// WPBakery doesn't ship a multi-select primitive. We register one via
	// vc_add_shortcode_param(): it tells WPBakery to call our renderer when
	// a row's params include `'type' => 'pkwy_mux_multiselect'`.
	//
	// The output has two coupled parts:
	//   1. <input type="hidden" class="wpb_vc_param_value" name="..."> — the
	//      element WPBakery's JS reads on save. Holds a comma-separated
	//      string of selected stream IDs.
	//   2. <select multiple> — the user-facing control. On change, our
	//      inline JS rebuilds the hidden input's value from the select's
	//      currently-selected options.
	//
	// WPBakery re-renders param HTML every time the row settings dialog
	// opens, so we don't have to worry about state leaking across opens.
	// `_pkwyBound` flag prevents double-binding within a single open.
	// -------------------------------------------------------------------------

	public function register_param_type() {

		if ( ! function_exists( 'vc_add_shortcode_param' ) ) {
			return;
		}
		// Idempotent — vc_add_shortcode_param is safe to call repeatedly,
		// but no-op the work past the first run.
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;

		vc_add_shortcode_param( 'pkwy_mux_multiselect', array( __CLASS__, 'render_param' ) );
	}

	/**
	 * Render the <select multiple> + hidden-input pair WPBakery's edit form
	 * embeds when a param of type `pkwy_mux_multiselect` is shown.
	 *
	 * @param array  $settings WPBakery passes the entire param spec here.
	 * @param string $value    Current saved value (comma-separated IDs).
	 * @return string HTML.
	 */
	public static function render_param( $settings, $value ) {

		$param_name = isset( $settings['param_name'] ) ? (string) $settings['param_name'] : '';
		$type       = isset( $settings['type'] ) ? (string) $settings['type'] : 'pkwy_mux_multiselect';
		$value      = (string) $value;
		$selected   = array_filter( array_map( 'trim', explode( ',', $value ) ) );

		$values = array();
		if ( isset( $settings['value'] ) && is_array( $settings['value'] ) ) {
			$values = $settings['value'];
		}

		// Empty-pool guidance — render a friendly note instead of an empty
		// <select> that looks broken.
		if ( empty( $values ) ) {
			$msg = esc_html__( 'No streams found yet. Create one or more entries under Streams → Add New, then return to this row.', 'pkwy-mux' );
			return '<input type="hidden" name="' . esc_attr( $param_name ) . '" class="wpb_vc_param_value ' . esc_attr( $param_name ) . ' ' . esc_attr( $type ) . '_field" value="" />'
				. '<p style="color:#646970;font-style:italic;">' . $msg . '</p>';
		}

		// Build option tags — preserve insertion order from the choices map
		// so the list matches what pkwy-mux's own dropdown shows.
		$opts = '';
		foreach ( $values as $label => $val ) {
			$is_sel = in_array( (string) $val, $selected, true ) ? ' selected' : '';
			$opts  .= sprintf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $val ),
				$is_sel,
				esc_html( (string) $label )
			);
		}

		// Visible select sized to show 4–12 options at once. For longer
		// lists the user scrolls within the control.
		$rows = max( 4, min( 12, count( $values ) ) );

		// Unique DOM id so multiple instances on the same page (e.g. two
		// nested rows in the row dialog) don't collide.
		$dom_id = 'pkwy_mux_pool_' . wp_generate_uuid4();

		ob_start();
		?>
		<input type="hidden"
			id="<?php echo esc_attr( $dom_id ); ?>_hidden"
			name="<?php echo esc_attr( $param_name ); ?>"
			class="wpb_vc_param_value <?php echo esc_attr( $param_name ); ?> <?php echo esc_attr( $type ); ?>_field"
			value="<?php echo esc_attr( $value ); ?>" />
		<select id="<?php echo esc_attr( $dom_id ); ?>"
			multiple
			size="<?php echo (int) $rows; ?>"
			data-pkwy-mux-multiselect="<?php echo esc_attr( $param_name ); ?>"
			style="width:100%;min-height:120px;font-family:inherit;font-size:13px;">
			<?php echo $opts; // already escaped per-option ?>
		</select>
		<script>
		(function () {
			var sel = document.getElementById(<?php echo wp_json_encode( $dom_id ); ?>);
			if (!sel || sel._pkwyBound) { return; }
			sel._pkwyBound = true;
			var hidden = document.getElementById(<?php echo wp_json_encode( $dom_id . '_hidden' ); ?>);
			if (!hidden) { return; }
			function syncHidden() {
				var picked = [];
				for (var i = 0; i < sel.options.length; i++) {
					if (sel.options[i].selected) {
						picked.push(sel.options[i].value);
					}
				}
				hidden.value = picked.join(',');
				// Tell WPBakery the field changed so it marks the form dirty.
				try {
					var ev = new Event('change', { bubbles: true });
					hidden.dispatchEvent(ev);
				} catch (e) {
					// IE / older Safari fallback.
					var ev2 = document.createEvent('HTMLEvents');
					ev2.initEvent('change', true, false);
					hidden.dispatchEvent(ev2);
				}
			}
			sel.addEventListener('change', syncHidden);
			// Initial sync — covers the case where the saved hidden value is
			// stale relative to what's actually selected in the rendered
			// options (shouldn't happen, but cheap insurance).
			syncHidden();
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// vc_add_param: the multiselect picker.
	// -------------------------------------------------------------------------

	public function add_params() {

		if ( ! function_exists( 'vc_add_param' ) ) {
			return;
		}

		// Reuse pkwy-mux's stream-list dataset. Background_Video::stream_choices()
		// is a public static helper (added in pkwy-mux v0.7.0) returning
		// `[ id => "Title (status[, audio])" ]`. WPBakery's multiselect param
		// wants `[ "Label" => value ]` — invert.
		$choices = \PKWY_MUX\Background_Video::stream_choices();
		$values  = array();
		foreach ( $choices as $stream_id => $label ) {
			$values[ (string) $label ] = (string) (int) $stream_id;
		}

		// Use our custom `pkwy_mux_multiselect` param type — a native
		// <select multiple> element. Cmd-click (Mac) / Ctrl-click (Windows)
		// to add/remove selections, single compact control regardless of
		// pool size, every stream title visible inline.
		$param = array(
			'type'        => 'pkwy_mux_multiselect',
			'param_name'  => self::PARAM_NAME,
			'heading'     => __( 'MUX Stream Background — Random Pool', 'pkwy-mux' ),
			'description' => __( 'Hold Cmd (Mac) / Ctrl (Windows) to select 2 or more streams. On each page load one is selected at random and played as the row background. Overrides the single "MUX Stream Background" picker above when set. Empty pool → falls through to the single picker.', 'pkwy-mux' ),
			'value'       => $values,
			'group'       => 'Background',
			'edit_field_class' => 'vc_col-sm-12',
		);

		// (Empty-pool case is handled inside the custom renderer — it shows
		// a "create a stream first" note instead of an empty <select>.)

		// Force-load the lean-mapped row before vc_add_param queues against
		// it (same trick pkwy-mux uses). vc_row's params don't load until
		// first access; calling getParam() triggers that load.
		if ( class_exists( '\\WPBMap' ) ) {
			\WPBMap::getParam( 'vc_row', 'el_class' );
			\WPBMap::getParam( 'full_width_section', 'el_class' );
		}

		vc_add_param( 'vc_row',             $param );
		vc_add_param( 'full_width_section', $param );
	}

	// -------------------------------------------------------------------------
	// shortcode_atts: blank pkwy-mux's single picker when pool is set.
	// -------------------------------------------------------------------------

	public function override_single_picker( $out, $pairs, $atts ) {
		if ( ! is_array( $atts ) ) {
			return $out;
		}
		if ( empty( $atts[ self::PARAM_NAME ] ) ) {
			return $out;
		}
		// Defense in depth — even if the editor accidentally set both fields,
		// the pool wins.
		$out['pkwy_mux_stream'] = '';
		return $out;
	}

	// -------------------------------------------------------------------------
	// do_shortcode_tag: inject our pool video element.
	// -------------------------------------------------------------------------

	public function inject_pool( $output, $tag, $attr, $m ) {

		if ( ! in_array( $tag, array( 'vc_row', 'full_width_section' ), true ) ) {
			return $output;
		}
		if ( ! is_array( $attr ) || empty( $attr[ self::PARAM_NAME ] ) ) {
			return $output;
		}

		// WPBakery serializes multiselect as comma-separated string ids.
		$ids = array_filter( array_map( 'intval', explode( ',', (string) $attr[ self::PARAM_NAME ] ) ) );
		if ( empty( $ids ) ) {
			return $output;
		}

		// Resolve max-resolution: per-row override → plugin default → ''.
		$row_max_res = '';
		if ( isset( $attr['pkwy_mux_max_resolution'] ) && '' !== (string) $attr['pkwy_mux_max_resolution'] ) {
			$row_max_res = \PKWY_MUX\Render::sanitize_resolution( $attr['pkwy_mux_max_resolution'] );
		}
		if ( '' === $row_max_res ) {
			$settings = \PKWY_MUX\Plugin::settings();
			if ( isset( $settings['default_bg_max_resolution'] ) ) {
				$row_max_res = \PKWY_MUX\Render::sanitize_resolution( $settings['default_bg_max_resolution'] );
			}
		}

		// Build the pool. Drop entries that don't have a playback ID yet.
		// Per the user's call we don't filter by status — but a stream
		// without a playback_id can't play, so it has to be skipped.
		$pool = array();
		foreach ( $ids as $sid ) {
			$pb = (string) get_post_meta( $sid, PKWY_MUX_META_PLAYBACK_ID, true );
			if ( '' === $pb ) {
				continue;
			}
			$mt = (string) get_post_meta( $sid, PKWY_MUX_META_MEDIA_TYPE, true );
			if ( 'audio' === $mt ) {
				// Audio streams aren't usable as backgrounds. pkwy-mux makes
				// the same decision for the single picker.
				continue;
			}
			$pool[] = array(
				'id'  => $pb,
				'max' => $row_max_res,
			);
		}

		if ( empty( $pool ) ) {
			// Entire pool was unplayable. Render the row without a video bg.
			return $output;
		}

		// Pick a poster — first stream in the pool with a resolvable image.
		// Visitors see this until the JS picks the actual stream and HLS.js
		// loads the first frame. (Mux thumbnails for the chosen stream
		// require knowing the pick at render time, which we don't have on
		// the server. Picking the first one's poster is the best we can do
		// without an extra round-trip.)
		$poster = $this->resolve_first_poster( $ids );

		// Element shape mirrors pkwy-mux's inject_row_background output so
		// pkwy-mux's CSS, HLS.js attach, and visibility-pause behavior all
		// apply unchanged.
		$res_attr = '' !== $row_max_res ? ' data-pkwy-mux-max-resolution="' . esc_attr( $row_max_res ) . '"' : '';
		$mux_video = sprintf(
			'<video class="nectar-video-bg pkwy-mux-bg" data-pkwy-mux-randomizer-pool="%1$s"%2$s%3$s width="1800" height="700" preload="auto" loop autoplay muted playsinline></video>',
			esc_attr( wp_json_encode( $pool ) ),
			'' !== $poster ? ' poster="' . esc_attr( $poster ) . '"' : '',
			$res_attr
		);

		// Force-enqueue our randomizer JS (which depends on pkwy-mux-public,
		// so that gets pulled in too).
		wp_enqueue_script( 'pkwy-mux-randomizer' );

		// Path A: Salient already rendered <video class="nectar-video-bg">
		// because the editor enabled `video_bg=true` with one of Salient's
		// own video fields → swap it.
		$re_video = '#<video\b[^>]*class="[^"]*\bnectar-video-bg\b[^"]*"[^>]*>.*?</video>#si';
		if ( preg_match( $re_video, $output ) ) {
			$replaced = preg_replace( $re_video, $mux_video, $output, 1 );
			if ( null !== $replaced && $replaced !== $output ) {
				return $replaced;
			}
		}

		// Path B: no video element to swap → inject after the row's opening
		// tag. Same overlay + nectar-video-wrap structure pkwy-mux uses.
		$wrapper = sprintf(
			'<div class="video-color-overlay row-bg-layer pkwy-mux-bg-overlay" data-color=""></div>' .
			'<div class="nectar-video-wrap row-bg-layer pkwy-mux-bg-wrap pkwy-mux-randomizer-wrap">' .
				'<div class="nectar-video-inner">%s</div>' .
			'</div>',
			$mux_video
		);

		$re_open = ( 'vc_row' === $tag )
			? '#(<div\b[^>]*class="[^"]*\bvc_row\b[^"]*"[^>]*>)#i'
			: '#(<div\b[^>]*class="[^"]*\bfull-width-section\b[^"]*"[^>]*>)#i';

		$count    = 0;
		$replaced = preg_replace( $re_open, '$1' . $wrapper, $output, 1, $count );
		if ( $count > 0 && null !== $replaced ) {
			return $replaced;
		}

		// Last resort: prepend.
		return $wrapper . $output;
	}

	/**
	 * Walk the pool in order and return the first usable poster URL.
	 * Reuses pkwy-mux's mux_thumbnail_url + per-stream thumbnail meta so
	 * the placeholder honors any per-stream "Thumbnail" picker selection.
	 */
	private function resolve_first_poster( $ids ) {
		foreach ( $ids as $sid ) {
			$pb = (string) get_post_meta( $sid, PKWY_MUX_META_PLAYBACK_ID, true );
			if ( '' === $pb ) {
				continue;
			}
			// ACF custom poster on the stream wins.
			$override = get_post_meta( $sid, 'pkwy_stream_poster', true );
			if ( '' !== (string) $override ) {
				$src = wp_get_attachment_image_url( (int) $override, 'large' );
				if ( $src ) {
					return $src;
				}
			}
			if ( has_post_thumbnail( $sid ) ) {
				$src = (string) get_the_post_thumbnail_url( $sid, 'large' );
				if ( '' !== $src ) {
					return $src;
				}
			}
			return \PKWY_MUX\Render::mux_thumbnail_url( $pb, array(
				'width'    => 1920,
				'time'     => \PKWY_MUX\Render::stream_thumb_time( $sid ),
				'fit_mode' => \PKWY_MUX\Render::stream_thumb_fit( $sid ),
			) );
		}
		return '';
	}
}
