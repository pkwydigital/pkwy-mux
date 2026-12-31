/**
 * PKWY MUX — front-end glue.
 *
 * Two responsibilities:
 *
 * 1. Salient's lightbox handler (Magnific Popup, attached to anchors with
 *    class `.pp` or `.nectar_video_lightbox`) was designed for YouTube /
 *    Vimeo iframes and self-hosted MP4s. Our hash-style hrefs (`#pkwy-mux-…`)
 *    point at hidden inline DOM containing a <mux-player>. Most flavors of
 *    Magnific Popup will treat hash hrefs as inline targets automatically —
 *    but if the theme's binding short-circuits hash hrefs we provide a
 *    `:not-handled` click fallback that opens the container in Magnific
 *    Popup directly when jQuery + magnificPopup are present.
 *
 * 2. Pause playback on lightbox close — we ask the embedded mux-player to
 *    pause when the popup closes, so closing the modal doesn't leave audio
 *    playing in the background.
 */
(function () {
	'use strict';

	// Tell other scripts what happened. Listeners cannot break the player:
	// the browser reports their errors without passing them on to us.
	function emit(target, name, detail) {
		target.dispatchEvent(new CustomEvent('pkwy-mux:' + name, { bubbles: true, detail: detail || {} }));
	}
	var announced = false;

	function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

	// 1) Hash-href lightbox triggers — fallback handler.
	function bindLightboxFallback() {
		var $ = window.jQuery;
		var triggers = $$('.pkwy-mux-lightbox-trigger[href^="#pkwy-mux-inline-"]');
		triggers.forEach(function (a) {
			if (a.dataset.pkwyMuxBound === '1') { return; }
			a.dataset.pkwyMuxBound = '1';
			a.addEventListener('click', function (e) {
				// If Salient's Magnific Popup already handled it, the DOM target
				// will be visible inside an .mfp-content wrapper — do nothing.
				var targetId = (a.getAttribute('href') || '').replace(/^#/, '');
				var inline   = document.getElementById(targetId);
				if (!inline) { return; }

				// If a popup is already open with our target, no-op.
				if (inline.closest && inline.closest('.mfp-content')) { return; }

				// If jQuery+magnificPopup are available, open it ourselves.
				if ($ && $.fn && $.fn.magnificPopup) {
					e.preventDefault();
					$.magnificPopup.open({
						items: { src: '#' + targetId, type: 'inline' },
						type: 'inline',
						removalDelay: 150,
						mainClass: 'mfp-fade pkwy-mux-mfp',
						callbacks: {
							close: function () { pauseAllPlayers(inline); }
						}
					});
				}
				// Otherwise let the theme's own handler take over (or do nothing).
			});
		});
	}

	function pauseAllPlayers(root) {
		(root || document).querySelectorAll('mux-player').forEach(function (p) {
			try { p.pause(); } catch (e) {}
			try { p.currentTime = 0; } catch (e) {}
		});
	}

	// 2) Pause players when any modal closes (covers cases where a different
	//    handler opened the popup).
	document.addEventListener('mfpClose', function () { pauseAllPlayers(document); });
	if (window.jQuery) {
		window.jQuery(document).on('mfpClose', function () { pauseAllPlayers(document); });
	}

	// 3) Background-video swap — page header, nectar slider, anywhere else
	//    Background_Video::collect_and_emit() decides to inject a target.
	function swapBackgrounds() {
		var targets = window.__pkwyMuxBackgrounds;
		if (!targets || !targets.length) { return; }

		targets.forEach(function (t) {
			if (!t || !t.playback_id) { return; }

			// Inject mode: Salient's page-header container exists (image bg,
			// no bg, etc.) but no <video> for us to swap. We append a full
			// nectar-video-wrap > nectar-video-inner > <mux-video> structure
			// inside the first matching container.
			if (t.mode === 'inject' && t.selectors && t.selectors.length) {
				var container = null;
				for (var i = 0; i < t.selectors.length; i++) {
					container = document.querySelector(t.selectors[i]);
					if (container) { break; }
				}
				if (!container) { return; }
				if (container.querySelector('.pkwy-mux-bg-injected')) { return; } // already done

				var cs = window.getComputedStyle(container);
				if (cs && cs.position === 'static') {
					container.style.position = 'relative';
				}

				var wrap  = document.createElement('div');
				wrap.className = 'nectar-video-wrap pkwy-mux-bg-injected';
				var inner = document.createElement('div');
				inner.className = 'nectar-video-inner';
				inner.appendChild(buildBgVideo(t, null));
				wrap.appendChild(inner);
				container.insertBefore(wrap, container.firstChild);
				return;
			}

			// Replace mode: swap an existing <video class="nectar-video-bg">
			// (rendered by Salient when video_bg=on but with the wrong/missing source).
			var existing = document.querySelector(t.selector);
			if (existing && existing.dataset && existing.dataset.pkwyMuxAttached === '1') {
				return;
			}
			if (existing) {
				replaceVideoWithBg(existing, t);
			} else if (t.container_selector) {
				var fallback = document.querySelector(t.container_selector);
				if (fallback) {
					fallback.appendChild(buildBgVideo(t, /* fromExisting */ null));
				}
			}
		});

		// Whether we replaced/injected, attach HLS.js to anything new that
		// carries the data attribute. Also handles server-side rendered
		// `<video class="nectar-video-bg" data-pkwy-mux-playback="...">`
		// from VC_Salient_Extensions::inject_row_background().
		attachHls();
	}

	// Build a plain <video class="nectar-video-bg"> with a data attribute
	// that attachHls() will use to wire up the MUX HLS source. This matches
	// Salient's native video-bg DOM exactly, so Salient's CSS applies as-is.
	function buildBgVideo(t, fromExisting) {
		var v = document.createElement('video');
		v.className = 'nectar-video-bg pkwy-mux-bg';
		if (fromExisting && fromExisting.className) {
			fromExisting.className.split(/\s+/).forEach(function (c) {
				if (c && c !== 'nectar-video-bg' && c !== 'nectar-lazy-video' && v.className.indexOf(c) === -1) {
					v.classList.add(c);
				}
			});
		}
		v.dataset.pkwyMuxPlayback = t.playback_id;
		if (t.max_resolution) { v.dataset.pkwyMuxMaxResolution = t.max_resolution; }
		if (t.min_resolution) { v.dataset.pkwyMuxMinResolution = t.min_resolution; }
		v.setAttribute('preload', 'auto');
		v.setAttribute('loop', '');
		v.setAttribute('autoplay', '');
		v.setAttribute('muted', '');
		v.setAttribute('playsinline', '');
		v.muted = true;          // some browsers require the property too
		v.autoplay = true;
		v.loop = true;
		v.playsInline = true;
		var poster = t.poster || (fromExisting && fromExisting.getAttribute('poster')) || '';
		if (poster) { v.setAttribute('poster', poster); }
		v.setAttribute('width',  '1800');
		v.setAttribute('height', '700');
		v.dataset.pkwyMuxBound = '1';
		return v;
	}

	function replaceVideoWithBg(videoEl, t) {
		var v = buildBgVideo(t, videoEl);
		if (videoEl.getAttribute('width'))  { v.setAttribute('width',  videoEl.getAttribute('width')); }
		if (videoEl.getAttribute('height')) { v.setAttribute('height', videoEl.getAttribute('height')); }
		videoEl.parentNode.insertBefore(v, videoEl);
		videoEl.parentNode.removeChild(videoEl);
	}

	// Should this browser use its own HLS support instead of HLS.js?
	//
	// Only Safari and iOS genuinely play HLS natively, and there they do it
	// better than HLS.js (hardware decode, lower power). canPlayType on its own
	// cannot answer the question: every Chromium browser reports "maybe" for the
	// HLS mime type and then fails to play it. That is what broke background
	// video in Chrome — the <video> was handed the .m3u8 directly and ended up
	// with error 4 (SRC_NOT_SUPPORTED), readyState 0 and a frozen poster, while
	// the loaded, working copy of HLS.js was never reached.
	function prefersNativeHls(v) {
		if (!v.canPlayType('application/vnd.apple.mpegurl')) { return false; }
		var ua = navigator.userAgent;
		// Chromium and Firefox builds all carry "Safari" in the UA, so exclude them.
		var isAppleBrowser = /safari/i.test(ua) &&
			!/chrome|chromium|crios|edg|android|firefox|fxios|opr|samsungbrowser/i.test(ua);
		// iPadOS reports itself as Macintosh; touch support tells the two apart.
		var isIOS = /iphone|ipad|ipod/i.test(ua) ||
			(/macintosh/i.test(ua) && 'ontouchend' in document);
		return isAppleBrowser || isIOS;
	}

	// Attach HLS to every <video class="nectar-video-bg"> that carries a
	// data-pkwy-mux-playback attribute. HLS.js wherever it works, native HLS
	// on Apple browsers, and native as a last resort if HLS.js never arrives.
	function attachHls() {
		var vids = document.querySelectorAll('video.nectar-video-bg[data-pkwy-mux-playback]');
		if (!vids.length) { return; }

		vids.forEach(function (v) {
			if (v.dataset.pkwyMuxAttached === '1') { return; }
			var pbid = v.dataset.pkwyMuxPlayback;
			if (!pbid) { return; }
			var url = 'https://stream.mux.com/' + pbid + '.m3u8';
			// Append Mux playback modifiers from data attributes.
			// Reference: https://www.mux.com/docs/guides/modify-playback-behavior
			var params = [];
			if (v.dataset.pkwyMuxMaxResolution) {
				params.push('max_resolution=' + encodeURIComponent(v.dataset.pkwyMuxMaxResolution));
			}
			if (v.dataset.pkwyMuxMinResolution) {
				params.push('min_resolution=' + encodeURIComponent(v.dataset.pkwyMuxMinResolution));
			}
			if (params.length) {
				url += '?' + params.join('&');
			}
			v.dataset.pkwyMuxAttached = '1';

			// Safari + iOS — native HLS.
			function attachNative() {
				if (!v.canPlayType('application/vnd.apple.mpegurl')) { return; }
				v.src = url;
				emit(v, 'background-attached', { playbackId: pbid, hls: null });
				v.play().catch(function () { /* autoplay-with-sound block, fine */ });
			}
			if (prefersNativeHls(v)) {
				attachNative();
				return;
			}

			// Everywhere else — wait for HLS.js if it isn't loaded yet, then attach.
			function attach() {
				if (!window.Hls || !window.Hls.isSupported()) { attachNative(); return; }
				var hls = new window.Hls({ autoStartLoad: true, capLevelToPlayerSize: true });
				hls.loadSource(url);
				hls.attachMedia(v);
				emit(v, 'background-attached', { playbackId: pbid, hls: hls });
				hls.on(window.Hls.Events.MANIFEST_PARSED, function () {
					v.play().catch(function () {});
				});
			}
			if (window.Hls) {
				attach();
			} else {
				// HLS.js script may still be loading. Poll briefly, then fall
				// back to whatever the browser claims it can do on its own.
				var tries = 0;
				var iv = setInterval(function () {
					if (window.Hls) { clearInterval(iv); attach(); }
					else if (++tries > 50) { clearInterval(iv); attachNative(); }
				}, 100);
			}
		});
	}

	function init() {
		bindLightboxFallback();
		swapBackgrounds();
		// Server-side rendered <video class="nectar-video-bg" data-pkwy-mux-playback>
		// (from VC_Salient_Extensions::inject_row_background) needs HLS attached
		// directly — swapBackgrounds may not have any inject targets to process.
		attachHls();
		bindCarousels();
		bindHoverPosters();
		if (!announced) {
			announced = true; // once: a listener may ask for a rescan
			emit(document, 'ready');
		}
	}

	// -----------------------------------------------------------------
	// Hover-to-preview on archive cards.
	//
	// Stream archive items can opt in (via the Thumbnail picker on the
	// edit screen) to an animated WebP preview. Templates emit the
	// animated URL as `data-pkwy-mux-hover-poster` and the original
	// still URL as `data-pkwy-mux-still-poster` on the .thumb div. We
	// swap the background-image on mouseenter and back on mouseleave.
	// Touch devices get a delegated `touchstart` swap so tap-and-hold
	// still triggers the preview.
	// -----------------------------------------------------------------
	function bindHoverPosters() {
		var nodes = document.querySelectorAll('[data-pkwy-mux-hover-poster]:not([data-pkwy-mux-hover-bound])');
		Array.prototype.forEach.call(nodes, function (el) {
			el.setAttribute('data-pkwy-mux-hover-bound', '1');
			var hover = el.getAttribute('data-pkwy-mux-hover-poster');
			var still = el.getAttribute('data-pkwy-mux-still-poster') || '';
			if (!hover) { return; }

			// Pre-warm the animated WebP so the swap is instant. Cheap,
			// fire-and-forget — Mux serves the file from the same Image
			// API origin as the still poster.
			var img = new Image();
			img.referrerPolicy = 'no-referrer-when-downgrade';
			img.src = hover;

			el.addEventListener('mouseenter', function () {
				el.style.backgroundImage = 'url("' + hover + '")';
			});
			el.addEventListener('mouseleave', function () {
				el.style.backgroundImage = still ? 'url("' + still + '")' : '';
			});
			// Touch — first tap starts preview, second triggers the link.
			// We don't preventDefault, so the link click still works.
			el.addEventListener('touchstart', function () {
				el.style.backgroundImage = 'url("' + hover + '")';
			}, { passive: true });
		});
	}

	// -----------------------------------------------------------------
	// Carousel binding for [pkwy_mux_playlist layout="carousel"].
	//
	// Pure scroll-snap, no Slick/Swiper. We wire prev/next buttons,
	// dots, and keyboard nav, and we update the active dot when the
	// user drags / scrolls manually.
	// -----------------------------------------------------------------
	function bindCarousels() {
		var carousels = document.querySelectorAll('[data-pkwy-mux-carousel]:not([data-pkwy-mux-carousel-bound])');
		Array.prototype.forEach.call(carousels, function (root) {
			root.setAttribute('data-pkwy-mux-carousel-bound', '1');

			var track = root.querySelector('.pkwy-mux-carousel-track');
			if (!track) { return; }
			var items = track.querySelectorAll('.pkwy-mux-playlist__item');
			if (!items.length) { return; }
			var prev = root.querySelector('.pkwy-mux-carousel-btn--prev');
			var next = root.querySelector('.pkwy-mux-carousel-btn--next');
			var dots = root.querySelectorAll('.pkwy-mux-carousel-dot');

			function visibleIndex() {
				// Index of the first item whose left edge is inside the viewport
				// (within a 4px tolerance to absorb sub-pixel rounding).
				var trackLeft = track.scrollLeft;
				for (var i = 0; i < items.length; i++) {
					var x = items[i].offsetLeft - track.offsetLeft;
					if (x + 4 >= trackLeft) { return i; }
				}
				return items.length - 1;
			}

			function scrollToIndex(idx) {
				if (idx < 0) { idx = 0; }
				if (idx > items.length - 1) { idx = items.length - 1; }
				var x = items[idx].offsetLeft - track.offsetLeft;
				track.scrollTo({ left: x, behavior: 'smooth' });
			}

			var lastIndex = null;
			function updateActiveDot() {
				var idx = visibleIndex();
				if (lastIndex !== null && idx !== lastIndex) {
					emit(root, 'carousel-change', { index: idx, count: items.length });
				}
				lastIndex = idx;
				Array.prototype.forEach.call(dots, function (d, i) {
					d.classList.toggle('is-active', i === idx);
					d.setAttribute('aria-selected', i === idx ? 'true' : 'false');
				});
				if (prev) { prev.disabled = (idx === 0); }
				if (next) { next.disabled = (idx === items.length - 1); }
			}

			if (prev) {
				prev.addEventListener('click', function () { scrollToIndex(visibleIndex() - 1); });
			}
			if (next) {
				next.addEventListener('click', function () { scrollToIndex(visibleIndex() + 1); });
			}
			Array.prototype.forEach.call(dots, function (dot) {
				dot.addEventListener('click', function () {
					var i = parseInt(dot.getAttribute('data-pkwy-mux-dot'), 10) || 0;
					scrollToIndex(i);
				});
			});

			track.addEventListener('keydown', function (e) {
				if (e.key === 'ArrowLeft')  { scrollToIndex(visibleIndex() - 1); e.preventDefault(); }
				if (e.key === 'ArrowRight') { scrollToIndex(visibleIndex() + 1); e.preventDefault(); }
				if (e.key === 'Home')       { scrollToIndex(0); e.preventDefault(); }
				if (e.key === 'End')        { scrollToIndex(items.length - 1); e.preventDefault(); }
			});

			// Throttle scroll updates with rAF — track.scrollLeft fires on
			// every pixel during a drag, which is overkill for repainting
			// 5–20 dots.
			var raf = 0;
			track.addEventListener('scroll', function () {
				if (raf) { return; }
				raf = window.requestAnimationFrame(function () {
					raf = 0;
					updateActiveDot();
				});
			});

			updateActiveDot();
		});
	}

	// Pause MUX-driven background videos when the tab is in the background, and
	// resume them when it comes back. Saves CPU + battery + bandwidth on tabs
	// that are open but not currently visible. We only touch videos that we
	// attached HLS to (the data-pkwy-mux-attached marker), so we don't
	// interfere with other theme videos.
	document.addEventListener('visibilitychange', function () {
		var vids = document.querySelectorAll('video.nectar-video-bg[data-pkwy-mux-attached="1"]');
		Array.prototype.forEach.call(vids, function (v) {
			if (document.hidden) {
				try { v.pause(); } catch (e) {}
			} else {
				// Resume autoplay. Browsers will reject this if the user has
				// interacted with the tab in a way that revoked autoplay; we
				// catch and ignore — the muted autoplay condition still holds.
				try { v.play().catch(function () {}); } catch (e) {}
			}
		});
	});

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	// Re-bind after AJAX page loads (Salient ajax_navigation, etc.).
	document.addEventListener('pkwy-mux:rescan', init);

	// -----------------------------------------------------------------
	// Stream Transcript — expand/collapse with focus management.
	//
	// Both the opener button and the bottom close button carry an
	// aria-controls attribute pointing at the transcript region's id.
	// One delegated click handler covers any number of transcripts on
	// the page — no per-instance wiring needed.
	// -----------------------------------------------------------------
	document.addEventListener('click', function (e) {
		var btn = e.target.closest && e.target.closest('[data-pkwy-mux-transcript-opener], [data-pkwy-mux-transcript-closer]');
		if (!btn) { return; }
		e.preventDefault();

		var panelId = btn.getAttribute('aria-controls');
		var panel   = panelId ? document.getElementById(panelId) : null;
		if (!panel) { return; }

		// The opener is the source of truth for expanded state — even when
		// the closer was clicked, we read/write aria-expanded on the opener.
		var opener = document.querySelector('[aria-controls="' + panelId + '"][data-pkwy-mux-transcript-opener]');
		var isOpen = opener && opener.getAttribute('aria-expanded') === 'true';

		if (isOpen) {
			panel.setAttribute('hidden', '');
			if (opener) {
				opener.setAttribute('aria-expanded', 'false');
				opener.focus();
			}
		} else {
			panel.removeAttribute('hidden');
			if (opener) {
				opener.setAttribute('aria-expanded', 'true');
			}
			// tabindex=-1 makes the panel focusable for screen readers
			// without putting it in the tab order. focus() then jumps
			// the SR cursor into the transcript region so the user
			// starts reading from the top.
			panel.setAttribute('tabindex', '-1');
			panel.focus({ preventScroll: false });
		}
	});
}());
