<?php
/**
 * Background randomizer: a row can hold a pool of streams, and each page load
 * plays one at random. Was the separate plugin pkwy-mux-randomizer (0.1.3) and
 * keeps its namespace and field name, so saved rows need no change.
 *
 * Wires the VC_Extensions class and registers the public JS that picks.
 *
 * @package PKWY_MUX_RAND
 */

namespace PKWY_MUX_RAND;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static $instance = null;

	/** @var VC_Extensions */
	public $vc;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot() {
		$this->vc = new VC_Extensions();
		$this->vc->hooks();

		add_action( 'wp_enqueue_scripts', array( $this, 'register_public_assets' ) );
	}

	/**
	 * Register the dice-roll JS. We declare `pkwy-mux-public` as a dependency
	 * so two things are guaranteed:
	 *
	 *   1. pkwy-mux's JS loads first, defining the `pkwy-mux:rescan` event
	 *      listener we dispatch to.
	 *   2. WP only enqueues our script when the page also enqueues pkwy-mux's
	 *      — i.e. when the page actually has a MUX-driven video background.
	 *
	 * VC_Extensions::inject_pool() calls wp_enqueue_script() at injection
	 * time, which forces WP to also enqueue pkwy-mux-public (the dep), so
	 * both end up in the footer for any page that has a randomizer pool.
	 */
	public function register_public_assets() {
		if ( ! wp_script_is( 'pkwy-mux-randomizer', 'registered' ) ) {
			wp_register_script(
				'pkwy-mux-randomizer',
				PKWY_MUX_URL . 'public/js/randomizer.js',
				array( 'pkwy-mux-public' ),
				PKWY_MUX_VERSION,
				true
			);
		}
	}
}
