<?php
/**
 * Single + archive page templating for the Stream CPT.
 *
 * Two surfaces:
 *
 *  - Single stream page: we hook `the_content` and prepend the rendered
 *    `<mux-player>` so the theme's existing single.php chrome (Salient's
 *    in this case) wraps it automatically. No template override needed,
 *    so any theme works out of the box.
 *
 *  - Stream archive page: Salient's default archive.php renders a generic
 *    blog list which doesn't suit a video library. We provide a custom
 *    Salient-styled grid template via `template_include`. Themes can
 *    override by dropping `archive-pkwy_stream.php` into their theme root.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Templates {

	/**
	 * Set true when our custom single template is loaded for this request.
	 * The_content filter checks this and skips its auto-prepend (otherwise
	 * we'd render the player twice — once in the template, once injected
	 * into the_content).
	 */
	public static $custom_single_active = false;

	public function hooks() {
		add_filter( 'the_content', array( __CLASS__, 'prepend_player_on_single' ), 9 );
		add_filter( 'template_include', array( __CLASS__, 'override_single' ), 99 );
		add_filter( 'template_include', array( __CLASS__, 'override_archive' ), 99 );
	}

	/**
	 * Auto-prepend the rendered `<mux-player>` to the post content on the
	 * single Stream page. Theme's chrome (header, sidebar, footer) is left
	 * intact — we only touch the post content body.
	 */
	public static function prepend_player_on_single( $content ) {
		if ( ! is_singular( PKWY_MUX_CPT_STREAM ) ) {
			return $content;
		}
		if ( ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		// Custom single template renders the player itself — don't double-up.
		if ( self::$custom_single_active ) {
			return $content;
		}

		$post_id     = get_the_ID();
		$playback_id = (string) get_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, true );

		// If the stream isn't ready yet, fall back to a placeholder for
		// editors so they aren't staring at empty content.
		if ( '' === $playback_id ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				$status = (string) get_post_meta( $post_id, PKWY_MUX_META_STATUS, true );
				$placeholder = '<div class="pkwy-mux-placeholder pkwy-mux-placeholder--pending">' .
					esc_html( sprintf( /* translators: %s mux status */ __( 'PKWY MUX: stream is not ready yet (%s).', 'pkwy-mux' ), $status ? $status : 'no upload' ) ) .
				'</div>';
				return $placeholder . $content;
			}
			return $content;
		}

		$player = Render::stream(
			$post_id,
			array(
				'display' => 'auto',
			)
		);

		return '<div class="pkwy-mux-single">' . $player . '</div>' . $content;
	}

	/**
	 * Use our custom single template for Stream posts.
	 *
	 * Lookup order:
	 *   1. Theme's `single-pkwy_stream.php` (if present)
	 *   2. Plugin's bundled `templates/single-pkwy_stream.php`
	 *   3. Whatever WordPress was going to use otherwise
	 */
	public static function override_single( $template ) {

		// Stream CPT.
		if ( is_singular( PKWY_MUX_CPT_STREAM ) ) {
			$theme = locate_template( array( 'single-pkwy_stream.php' ) );
			if ( $theme ) {
				self::$custom_single_active = true;
				return $theme;
			}
			$plugin = PKWY_MUX_DIR . 'templates/single-pkwy_stream.php';
			if ( file_exists( $plugin ) ) {
				self::$custom_single_active = true;
				return $plugin;
			}
		}

		// Stream Playlist CPT.
		if ( is_singular( PKWY_MUX_CPT_STREAM_PLAYLIST ) ) {
			$theme = locate_template( array( 'single-pkwy_stream_playlist.php' ) );
			if ( $theme ) {
				self::$custom_single_active = true;
				return $theme;
			}
			$plugin = PKWY_MUX_DIR . 'templates/single-pkwy_stream_playlist.php';
			if ( file_exists( $plugin ) ) {
				self::$custom_single_active = true;
				return $plugin;
			}
		}

		return $template;
	}

	/**
	 * Use our custom archive template for the Stream CPT archive.
	 *
	 * Lookup order:
	 *   1. Theme's `archive-pkwy_stream.php` (if present)
	 *   2. Plugin's bundled `templates/archive-pkwy_stream.php`
	 *   3. Whatever WordPress was going to use otherwise
	 */
	public static function override_archive( $template ) {

		// Stream CPT archive.
		if ( is_post_type_archive( PKWY_MUX_CPT_STREAM ) ) {
			$theme = locate_template( array( 'archive-pkwy_stream.php' ) );
			if ( $theme ) { return $theme; }
			$plugin = PKWY_MUX_DIR . 'templates/archive-pkwy_stream.php';
			if ( file_exists( $plugin ) ) { return $plugin; }
		}

		// Stream Playlist CPT archive.
		if ( is_post_type_archive( PKWY_MUX_CPT_STREAM_PLAYLIST ) ) {
			$theme = locate_template( array( 'archive-pkwy_stream_playlist.php' ) );
			if ( $theme ) { return $theme; }
			$plugin = PKWY_MUX_DIR . 'templates/archive-pkwy_stream_playlist.php';
			if ( file_exists( $plugin ) ) { return $plugin; }
		}

		return $template;
	}
}
