<?php
/**
 * Salient Portfolio CPT integration.
 *
 * The Salient Portfolio plugin (post type `portfolio`) supports a featured
 * video that opens in a Magnific Popup lightbox via the helper
 * `nectar_portfolio_video_popup_link()` (in salient-portfolio/includes/
 * frontend/helpers.php). Out of the box that helper accepts a YouTube /
 * Vimeo embed (`_nectar_video_embed`) or a self-hosted .mp4
 * (`_nectar_video_m4v`). This class adds a third option: a MUX Stream.
 *
 * Override strategy
 * -----------------
 * Salient declares its helper inside `if ( ! function_exists() )`. We
 * declare a global drop-in replacement first by `require_once`-ing
 * portfolio-popup-fn.php from this file, which is itself `require_once`d
 * from the plugin bootstrap at file-include time. When pkwy-mux loads
 * before salient-portfolio (the typical case on Salient sites where the
 * portfolio plugin was active first and the user adds pkwy-mux), this
 * race is already lost — Salient's version wins. We surface that
 * condition as an admin notice so the user knows the integration is
 * dormant for this install. (Resolution: deactivate salient-portfolio,
 * activate pkwy-mux first, reactivate salient-portfolio. Or rely on the
 * admin metabox alone — it still records the picker value, ready to be
 * used the next time the override does take effect.)
 *
 * Either way, the admin metabox + list-table column always render.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Pull in the global function override at file-include time so we have the
// best chance of winning the function_exists() race against Salient.
require_once __DIR__ . '/portfolio-popup-fn.php';

class Portfolio {

	const META_KEY = '_pkwy_mux_portfolio_stream';

	public function hooks() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post_portfolio', array( $this, 'save_metabox' ), 10, 2 );

		// List-table column.
		add_filter( 'manage_portfolio_posts_columns', array( $this, 'admin_column' ) );
		add_action( 'manage_portfolio_posts_custom_column', array( $this, 'admin_column_render' ), 10, 2 );

		// Late-loading admin notice when our override didn't win the race.
		add_action( 'admin_notices', array( $this, 'maybe_admin_notice_override_lost' ) );
	}

	public function register_metabox() {
		if ( ! post_type_exists( 'portfolio' ) ) {
			return;
		}
		add_meta_box(
			'pkwy_mux_portfolio_stream',
			__( 'PKWY MUX Stream (popup video)', 'pkwy-mux' ),
			array( $this, 'render_metabox' ),
			'portfolio',
			'side',
			'default'
		);
	}

	public function render_metabox( $post ) {
		$current = (int) get_post_meta( $post->ID, self::META_KEY, true );
		wp_nonce_field( 'pkwy_mux_portfolio_stream_' . $post->ID, 'pkwy_mux_portfolio_stream_nonce' );

		// Reuse the picker dataset from Background_Video so labels / sort /
		// status decoration stay consistent across all three pickers (Nectar
		// Slider, VC element, Portfolio).
		$choices = Background_Video::stream_choices();

		echo '<p><label for="pkwy_mux_portfolio_stream"><strong>' . esc_html__( 'Stream', 'pkwy-mux' ) . '</strong></label></p>';
		echo '<select id="pkwy_mux_portfolio_stream" name="pkwy_mux_portfolio_stream" style="width:100%;">';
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

		echo '<p class="description">';
		esc_html_e( 'When set, the project\'s "Watch Video" lightbox plays this Stream via mux-player. Overrides Salient\'s YouTube / Vimeo / MP4 fields. Leave blank to use Salient\'s default video meta.', 'pkwy-mux' );
		echo '</p>';

		if ( $current > 0 ) {
			$pb = (string) get_post_meta( $current, PKWY_MUX_META_PLAYBACK_ID, true );
			$st = (string) get_post_meta( $current, PKWY_MUX_META_STATUS, true );
			$mt = (string) get_post_meta( $current, PKWY_MUX_META_MEDIA_TYPE, true );
			echo '<p style="font-size:11px;color:#646970;margin-top:8px;">';
			printf(
				/* translators: 1: status, 2: media type, 3: playback id */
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

	public function save_metabox( $post_id, $post = null ) {
		if ( ! isset( $_POST['pkwy_mux_portfolio_stream_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pkwy_mux_portfolio_stream_nonce'] ) ), 'pkwy_mux_portfolio_stream_' . (int) $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$want = isset( $_POST['pkwy_mux_portfolio_stream'] ) ? (int) $_POST['pkwy_mux_portfolio_stream'] : 0;
		if ( $want > 0 && PKWY_MUX_CPT_STREAM === get_post_type( $want ) ) {
			update_post_meta( $post_id, self::META_KEY, $want );
		} else {
			delete_post_meta( $post_id, self::META_KEY );
		}
	}

	public function admin_column( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['pkwy_mux_stream'] = __( 'MUX Stream', 'pkwy-mux' );
			}
		}
		return $new;
	}

	public function admin_column_render( $col, $post_id ) {
		if ( 'pkwy_mux_stream' !== $col ) {
			return;
		}
		$stream_id = (int) get_post_meta( $post_id, self::META_KEY, true );
		if ( $stream_id <= 0 ) {
			echo '—';
			return;
		}
		$title  = get_the_title( $stream_id );
		$status = (string) get_post_meta( $stream_id, PKWY_MUX_META_STATUS, true );
		$edit   = get_edit_post_link( $stream_id );
		if ( $edit ) {
			echo '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>';
		} else {
			echo esc_html( $title );
		}
		if ( '' !== $status ) {
			echo ' <span class="pkwy-mux-status pkwy-mux-status--' . esc_attr( sanitize_html_class( $status ) ) . '">' . esc_html( $status ) . '</span>';
		}
	}

	/**
	 * Detect when our override didn't win the race against Salient and
	 * surface a clear admin notice on the Portfolio admin pages. Without
	 * this the integration would silently no-op on the front-end and
	 * editors would think the metabox value is broken.
	 */
	public function maybe_admin_notice_override_lost() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'portfolio' !== $screen->post_type ) {
			return;
		}
		if ( ! post_type_exists( 'portfolio' ) ) {
			return;
		}
		if ( ! function_exists( 'nectar_portfolio_video_popup_link' ) ) {
			return;
		}
		try {
			$ref  = new \ReflectionFunction( 'nectar_portfolio_video_popup_link' );
			$file = (string) $ref->getFileName();
		} catch ( \Throwable $e ) {
			return;
		}
		// Our copy lives under PKWY_MUX_DIR. If that's where the loaded
		// function came from, the override succeeded — bail.
		$ours = false;
		if ( defined( 'PKWY_MUX_DIR' ) && '' !== PKWY_MUX_DIR ) {
			$ours = ( false !== strpos( wp_normalize_path( $file ), wp_normalize_path( PKWY_MUX_DIR ) ) );
		}
		if ( $ours ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo wp_kses_post( __( '<strong>PKWY MUX:</strong> the Salient Portfolio video helper is being supplied by another plugin / theme, so the MUX Stream popup integration is dormant on this site. To activate it: deactivate Salient Portfolio, then activate it again with PKWY MUX already active. The metabox below still records your selection and will take effect once the override loads.', 'pkwy-mux' ) );
		echo '</p></div>';
	}
}
