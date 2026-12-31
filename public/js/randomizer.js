/**
 * PKWY MUX Background Randomizer — public JS.
 *
 * For each <video class="nectar-video-bg" data-pkwy-mux-randomizer-pool='[...]'>
 * on the page:
 *
 *   1. Parse the pool JSON.
 *   2. Pick one entry uniformly at random.
 *   3. Set data-pkwy-mux-playback (and data-pkwy-mux-max-resolution if set
 *      on the chosen pool entry).
 *   4. Mark the element as rolled so a re-run is idempotent.
 *
 * Then dispatch `pkwy-mux:rescan` — pkwy-mux's player.js listens for that
 * event and runs its attachHls() loop, which finds our (now-populated)
 * video element and attaches HLS.js as if it had been there from the start.
 *
 * Why client-side: WP Engine and other page-cache layers cache the rendered
 * HTML. If PHP picked the random stream, every cache hit would show the same
 * pick to every visitor until the cache rotated. Picking in the browser
 * means each visitor truly rolls their own dice on every page load, even
 * behind a CDN.
 */
(function () {
	'use strict';

	function rollPools() {
		var nodes = document.querySelectorAll('[data-pkwy-mux-randomizer-pool]:not([data-pkwy-mux-randomizer-rolled])');
		if (!nodes.length) { return; }

		Array.prototype.forEach.call(nodes, function (el) {
			var pool;
			try {
				pool = JSON.parse(el.getAttribute('data-pkwy-mux-randomizer-pool') || '[]');
			} catch (e) {
				// Malformed JSON — bail this element. Other pools on the page
				// still get rolled.
				el.setAttribute('data-pkwy-mux-randomizer-rolled', 'error');
				return;
			}
			if (!Array.isArray(pool) || pool.length === 0) {
				el.setAttribute('data-pkwy-mux-randomizer-rolled', 'empty');
				return;
			}

			var pick = pool[Math.floor(Math.random() * pool.length)];
			if (!pick || !pick.id) {
				el.setAttribute('data-pkwy-mux-randomizer-rolled', 'empty');
				return;
			}

			el.setAttribute('data-pkwy-mux-playback', pick.id);
			if (pick.max) {
				el.setAttribute('data-pkwy-mux-max-resolution', pick.max);
			}
			el.setAttribute('data-pkwy-mux-randomizer-rolled', '1');
		});

		// Hand off to pkwy-mux's HLS attach. The rescan event is part of
		// pkwy-mux's public surface (it re-runs its init() on this signal),
		// so attachHls() will pick up the now-populated video element.
		document.dispatchEvent(new CustomEvent('pkwy-mux:rescan'));
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', rollPools);
	} else {
		rollPools();
	}

	// Re-roll on AJAX page loads (Salient ajax_navigation) — same trigger
	// pkwy-mux's player.js listens to. Order matters: we re-roll first,
	// then dispatch the rescan. To avoid an infinite loop (pkwy-mux:rescan
	// → us re-rolling → rescan again), only re-roll elements that haven't
	// been rolled yet (selector :not([data-pkwy-mux-randomizer-rolled])).
	document.addEventListener('pkwy-mux:rescan', function (e) {
		// `e.target` is document on our self-dispatch; on Salient ajax events
		// it's typically document too. Either way, scan the whole DOM.
		var fresh = document.querySelectorAll('[data-pkwy-mux-randomizer-pool]:not([data-pkwy-mux-randomizer-rolled])');
		if (fresh.length > 0) {
			rollPools();
		}
	});
})();
