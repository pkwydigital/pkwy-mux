<?php
/**
 * Page-level background video for Salient pages.
 *
 * Surfaces handled here:
 *   1. Page header   — page-meta `pkwy_page_background_stream` (ACF, page-only)
 *   2. Nectar Slider — slide-meta `_nectar_media_pkwy_mux_stream` (added below)
 *
 * Why JS swap and not server-side post-processing?
 *   - The Page Header is rendered by the active theme (Salient), not by a
 *     shortcode we can filter. Output buffering the entire page to regex it
 *     is heavyweight and brittle.
 *   - The Nectar Slider helper functions are invoked from inside theme
 *     templates; same problem.
 *   - A small client-side swap keeps Salient's mobile fallback image,
 *     overlay, and lazy-load wrapper in place, and only replaces the
 *     `<video>` (or its `<source>`) with `<mux-video>`.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Background_Video {

	/**
	 * Targets emitted to the front-end JS.
	 *
	 * @var array<int, array{
	 *   selector: string,           // CSS selector to find the existing <video>
	 *   playback_id: string,        // MUX playback ID
	 *   poster: string,             // poster URL or ''
	 *   container_selector: string, // optional: where to insert if no <video> match
	 * }>
	 */
	private $targets = array();

	public function hooks() {
		add_action( 'wp_footer', array( $this, 'collect_and_emit' ), 9 );

		// Slide list-table column — quick visibility into which slides have a
		// Stream attached.
		add_filter( 'manage_nectar_slider_posts_columns', array( $this, 'slider_admin_column' ) );
		add_action( 'manage_nectar_slider_posts_custom_column', array( $this, 'slider_admin_column_render' ), 10, 2 );

		// Salient-native metabox on each Nectar Slider slide. Replaces the
		// raw `_nectar_media_pkwy_mux_stream` post-meta the user previously
		// had to set with a `<select>` populated from published Stream posts.
		// The slide post type is `nectar_slider`.
		add_action( 'add_meta_boxes', array( $this, 'register_slider_metabox' ) );
		add_action( 'save_post_nectar_slider', array( $this, 'save_slider_metabox' ), 10, 2 );
	}

	/**
	 * Register the "PKWY MUX Stream" metabox on the Nectar Slider slide edit
	 * screen. The metabox is high-priority so it lands near Salient's own
	 * media settings rather than at the bottom of the page.
	 */
	public function register_slider_metabox() {
		if ( ! post_type_exists( 'nectar_slider' ) ) {
			return;
		}
		add_meta_box(
			'pkwy_mux_nectar_slide_stream',
			__( 'PKWY MUX Stream (background)', 'pkwy-mux' ),
			array( $this, 'render_slider_metabox' ),
			'nectar_slider',
			'side',
			'default'
		);
	}

	public function render_slider_metabox( $post ) {
		$current = (int) get_post_meta( $post->ID, '_nectar_media_pkwy_mux_stream', true );
		wp_nonce_field( 'pkwy_mux_nectar_slide_stream_' . $post->ID, 'pkwy_mux_nectar_slide_stream_nonce' );

		$choices = self::stream_choices();

		echo '<p><label for="pkwy_mux_nectar_slide_stream"><strong>' . esc_html__( 'Stream', 'pkwy-mux' ) . '</strong></label></p>';
		echo '<select id="pkwy_mux_nectar_slide_stream" name="pkwy_mux_nectar_slide_stream" style="width:100%;">';
		echo '<option value="0">' . esc_html__( '— None —', 'pkwy-mux' ) . '</option>';
		foreach ( $choices as $stream_id => $label ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $stream_id,
				selected( $current, (int) $stream_id, false ),
				esc_html( $label )
			);
		}
		echo '</select>';

		echo '<p class="description">' . esc_html__( 'Choose a video Stream to play as this slide\'s background. Audio-only streams are skipped — the front-end never autoplays sound.', 'pkwy-mux' ) . '</p>';

		if ( $current > 0 ) {
			$pb = (string) get_post_meta( $current, PKWY_MUX_META_PLAYBACK_ID, true );
			$st = (string) get_post_meta( $current, PKWY_MUX_META_STATUS, true );
			$mt = (string) get_post_meta( $current, PKWY_MUX_META_MEDIA_TYPE, true );
			echo '<p style="font-size:11px;color:#646970;margin-top:8px;">';
			printf(
				/* translators: 1: status pill, 2: type, 3: playback id */
				esc_html__( 'Status: %1$s · Type: %2$s · Playback: %3$s', 'pkwy-mux' ),
				esc_html( $st ? $st : '—' ),
				esc_html( $mt ? ucfirst( $mt ) : '—' ),
				esc_html( $pb ? $pb : '—' )
			);
			echo '</p>';
			$edit = get_edit_post_link( $current );
			if ( $edit ) {
				echo '<p style="margin-top:4px;"><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Open this stream', 'pkwy-mux' ) . ' →</a></p>';
			}
		}
	}

	/**
	 * Save handler for the Nectar Slider stream picker. Honors the same
	 * `current_user_can('edit_post')` gate WP normally uses, so editors who
	 * can edit slides can change the picker — no extra capability tier.
	 */
	public function save_slider_metabox( $post_id, $post = null ) {
		if ( ! isset( $_POST['pkwy_mux_nectar_slide_stream_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pkwy_mux_nectar_slide_stream_nonce'] ) ), 'pkwy_mux_nectar_slide_stream_' . (int) $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$want = isset( $_POST['pkwy_mux_nectar_slide_stream'] ) ? (int) $_POST['pkwy_mux_nectar_slide_stream'] : 0;
		if ( $want > 0 && PKWY_MUX_CPT_STREAM === get_post_type( $want ) ) {
			update_post_meta( $post_id, '_nectar_media_pkwy_mux_stream', $want );
		} else {
			delete_post_meta( $post_id, '_nectar_media_pkwy_mux_stream' );
		}
	}

	/**
	 * Build the "stream label" map used by the picker. Mirrors VC_Element's
	 * dropdown source so we keep one dataset of labels in case it ever needs
	 * pagination or filtering.
	 *
	 * @return array<int,string> Stream post ID → "Title (status[, audio])"
	 */
	public static function stream_choices() {
		static $cache = null;
		if ( null !== $cache ) { return $cache; }

		// Same gate as VC_Element::stream_choices(): the list is edit-UI-only
		// (metaboxes, VC params), so skip the query on front-end requests.
		if ( ! Plugin::is_editor_context() ) {
			$cache = array();
			return $cache;
		}

		$q = new \WP_Query( array(
			'post_type'      => PKWY_MUX_CPT_STREAM,
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			'fields'         => 'ids',
		) );
		$out = array();
		foreach ( $q->posts as $sid ) {
			$title  = get_the_title( $sid );
			$status = (string) get_post_meta( $sid, PKWY_MUX_META_STATUS, true );
			$mtype  = (string) get_post_meta( $sid, PKWY_MUX_META_MEDIA_TYPE, true );
			$bits   = array();
			if ( '' !== $status )       { $bits[] = $status; }
			if ( 'audio' === $mtype )   { $bits[] = 'audio'; }
			$tag = ! empty( $bits ) ? ' (' . implode( ', ', $bits ) . ')' : '';
			$out[ (int) $sid ] = $title . $tag;
		}

		$cache = $out;
		return $cache;
	}

	/**
	 * Emit a single inline JSON+script in the footer with all the candidate
	 * targets discovered for this page render.
	 */
	public function collect_and_emit() {

		// Page-header background.
		// Strategy: inject a <mux-video> overlay into Salient's existing
		// page-header container. This works whether the page is configured
		// for image bg, video bg, or no bg — we don't depend on Salient
		// having rendered <video class="nectar-video-bg"> first.
		if ( is_singular() ) {
			$post_id   = (int) get_queried_object_id();
			$stream_id = $this->get_page_background_stream_id( $post_id );
			if ( $stream_id > 0 ) {
				$playback_id = (string) get_post_meta( $stream_id, PKWY_MUX_META_PLAYBACK_ID, true );
				if ( '' !== $playback_id ) {
					$settings = Plugin::settings();
					$max_res  = isset( $settings['default_bg_max_resolution'] ) ? $settings['default_bg_max_resolution'] : '1080p';
					$this->targets[] = array(
						'context'        => 'page_header',
						'mode'           => 'inject',
						'selectors'      => array(
							'#page-header-bg',
							'.page-header-bg-image',
							'.page-header-no-bg',
							'#page-header-wrap',
						),
						'playback_id'    => $playback_id,
						'poster'         => $this->resolve_poster( $stream_id, $playback_id ),
						'max_resolution' => Render::sanitize_resolution( $max_res ),
					);
				}
			}
		}

		// Nectar Slider — slide-level. The theme renders slides on certain
		// pages; we detect the slide loop via the [nectar_slider] shortcode.
		// We collect all `nectar_slider` posts referenced on this page and
		// check each for a MUX stream meta.
		$slider_targets = $this->collect_slider_targets();
		foreach ( $slider_targets as $t ) {
			$this->targets[] = $t;
		}

		if ( empty( $this->targets ) ) {
			return;
		}

		// Make sure HLS.js + our public JS are queued. We're on wp_footer
		// priority 9 and wp_print_footer_scripts runs at priority 20, so
		// these will be printed before the inline JSON below executes.
		VC_Salient_Extensions::enqueue_bg_video_assets();

		?>
		<script id="pkwy-mux-bg-targets">
		window.__pkwyMuxBackgrounds = <?php echo wp_json_encode( $this->targets ); ?>;
		</script>
		<?php
	}

	/**
	 * Resolve the page-background stream from ACF.
	 */
	private function get_page_background_stream_id( $post_id ) {

		$value = 0;
		if ( function_exists( 'get_field' ) ) {
			$value = get_field( 'pkwy_page_background_stream', $post_id );
		} else {
			$value = get_post_meta( $post_id, 'pkwy_page_background_stream', true );
		}

		// post_object can return ID, post object, or array depending on settings.
		if ( is_object( $value ) && isset( $value->ID ) ) {
			$value = (int) $value->ID;
		} elseif ( is_array( $value ) && isset( $value['ID'] ) ) {
			$value = (int) $value['ID'];
		} else {
			$value = (int) $value;
		}
		if ( $value <= 0 ) { return 0; }
		if ( PKWY_MUX_CPT_STREAM !== get_post_type( $value ) ) { return 0; }

		// Audio streams cannot be page backgrounds.
		$media_type = get_post_meta( $value, PKWY_MUX_META_MEDIA_TYPE, true );
		if ( 'audio' === $media_type ) {
			$this->log_audio_block( $post_id, $value );
			return 0;
		}

		$playback_id = (string) get_post_meta( $value, PKWY_MUX_META_PLAYBACK_ID, true );
		if ( '' === $playback_id ) {
			return 0;
		}
		return $value;
	}

	private function add_target_for_stream( $stream_id, $selector, $container_selector, $context ) {
		$playback_id = (string) get_post_meta( $stream_id, PKWY_MUX_META_PLAYBACK_ID, true );
		if ( '' === $playback_id ) {
			return;
		}
		$poster = $this->resolve_poster( $stream_id, $playback_id );

		$this->targets[] = array(
			'context'            => $context,
			'selector'           => $selector,
			'container_selector' => $container_selector,
			'playback_id'        => $playback_id,
			'poster'             => $poster,
		);
	}

	/**
	 * Discover slider video swaps. We only emit a target if the page actually
	 * renders a [nectar_slider id="…"] *and* one of the slider's slides has a
	 * MUX stream meta set.
	 */
	private function collect_slider_targets() {
		$out = array();

		$post = is_singular() ? get_post() : null;
		if ( ! $post || empty( $post->post_content ) ) {
			return $out;
		}

		// Find every [nectar_slider id|location="..."] in the post content.
		if ( ! preg_match_all( '#\[nectar_slider[^\]]*\]#i', (string) $post->post_content, $matches ) ) {
			return $out;
		}

		foreach ( $matches[0] as $shortcode ) {
			// Pull location/id attribute.
			$id = '';
			if ( preg_match( '#\bid="([^"]+)"#i', $shortcode, $mm ) ) {
				$id = $mm[1];
			} elseif ( preg_match( '#\blocation="([^"]+)"#i', $shortcode, $mm ) ) {
				$id = $mm[1];
			}
			if ( '' === $id ) {
				continue;
			}

			// Resolve to a slider post id.
			$slider = $this->find_slider_by_id_or_location( $id );
			if ( ! $slider ) {
				continue;
			}

			// Look for slides that belong to this slider with a MUX stream meta.
			// Salient doesn't store slides inside the slider; each slide is its
			// own `nectar_slider` post and the "id"/"location" we matched IS
			// already the slide's slug or term. Pass 4 will refine this.
			$slide_id = (int) $slider->ID;
			$mux_stream = (int) get_post_meta( $slide_id, '_nectar_media_pkwy_mux_stream', true );
			if ( $mux_stream <= 0 ) {
				continue;
			}
			$playback_id = (string) get_post_meta( $mux_stream, PKWY_MUX_META_PLAYBACK_ID, true );
			$media_type  = (string) get_post_meta( $mux_stream, PKWY_MUX_META_MEDIA_TYPE, true );
			if ( '' === $playback_id || 'audio' === $media_type ) {
				continue;
			}

			$out[] = array(
				'context'            => 'nectar_slider',
				'selector'           => '.nectar-slider-wrap[data-slider-id="' . $slide_id . '"] .slider-video',
				'container_selector' => '.nectar-slider-wrap[data-slider-id="' . $slide_id . '"] .video-wrap',
				'playback_id'        => $playback_id,
				'poster'             => $this->resolve_poster( $mux_stream, $playback_id ),
			);
		}

		return $out;
	}

	private function find_slider_by_id_or_location( $id ) {
		$slider = get_post( (int) $id );
		if ( $slider && 'nectar_slider' === $slider->post_type ) {
			return $slider;
		}
		$slider = get_page_by_path( (string) $id, OBJECT, 'nectar_slider' );
		if ( $slider ) { return $slider; }
		return null;
	}

	private function resolve_poster( $stream_id, $playback_id ) {
		$poster = get_post_meta( $stream_id, 'pkwy_stream_poster', true );
		if ( '' !== $poster && is_numeric( $poster ) ) {
			$src = wp_get_attachment_image_url( (int) $poster, 'large' );
			if ( $src ) { return $src; }
		}
		if ( has_post_thumbnail( $stream_id ) ) {
			$src = get_the_post_thumbnail_url( $stream_id, 'large' );
			if ( $src ) { return $src; }
		}
		// Mux Image API thumbnail. We honor the per-stream time / fit mode
		// chosen on the Stream edit screen via Render::mux_thumbnail_url(),
		// falling back to time=0 + default fit when no override exists.
		return Render::mux_thumbnail_url( $playback_id, array(
			'width'    => 1920,
			'time'     => Render::stream_thumb_time( $stream_id ),
			'fit_mode' => Render::stream_thumb_fit( $stream_id ),
		) );
	}

	/**
	 * Persist a transient flag so an admin notice can warn about audio
	 * streams used as backgrounds. (Visible only to logged-in editors.)
	 */
	private function log_audio_block( $page_id, $stream_id ) {
		if ( ! is_user_logged_in() ) {
			return;
		}
		set_transient(
			'pkwy_mux_audio_bg_' . $page_id,
			array(
				'page_id'   => $page_id,
				'stream_id' => $stream_id,
				'timestamp' => time(),
			),
			HOUR_IN_SECONDS
		);
	}

	// -------------------------------------------------------------------------
	// Slider admin column — gives editors a hint about the new MUX field.
	// -------------------------------------------------------------------------

	public function slider_admin_column( $cols ) {
		$cols['pkwy_mux_stream'] = __( 'MUX Stream', 'pkwy-mux' );
		return $cols;
	}

	public function slider_admin_column_render( $col, $post_id ) {
		if ( 'pkwy_mux_stream' !== $col ) {
			return;
		}
		$stream_id = (int) get_post_meta( $post_id, '_nectar_media_pkwy_mux_stream', true );
		if ( $stream_id > 0 ) {
			echo esc_html( get_the_title( $stream_id ) ) . ' (#' . (int) $stream_id . ')';
		} else {
			echo '—';
		}
	}
}
