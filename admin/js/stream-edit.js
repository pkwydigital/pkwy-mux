/* global pkwyMuxStream */
/**
 * Stream edit screen — wires <mux-uploader> to our REST endpoints.
 *
 * Flow:
 *   1. On user file pick: POST /create-upload (with filename + post_id) →
 *      receive { upload_id, url, post_id }. Set <mux-uploader endpoint="...">
 *      and re-dispatch the file event so the component starts the PUT.
 *      (mux-uploader has a `requestEndpoint` slot for async URL resolution
 *      via the `endpoint` attribute supporting a function in newer versions;
 *      we use the simpler "fetch URL up front, then set endpoint" pattern.)
 *   2. On `success` event: POST /attach to flip post status.
 *   3. Poll /stream/{id} every 4 seconds until status === 'ready' to
 *      refresh the displayed metadata + show the inline preview.
 */
(function () {
	'use strict';

	var uploader = document.getElementById('pkwy-mux-uploader');
	if (!uploader) { return; }

	var statusEl   = document.querySelector('[data-pkwy-mux-uploader-status]');
	var statusPill = document.querySelector('[data-pkwy-mux-status]');
	var typeEl     = document.querySelector('[data-pkwy-mux-type]');
	var durEl      = document.querySelector('[data-pkwy-mux-duration]');
	var resEl      = document.querySelector('[data-pkwy-mux-resolution]');
	var pbEl       = document.querySelector('[data-pkwy-mux-playback]');
	var asEl       = document.querySelector('[data-pkwy-mux-asset]');
	var fnEl       = document.querySelector('[data-pkwy-mux-filename]');
	var previewWrap = document.querySelector('.pkwy-mux-preview');
	var pollTimer  = null;

	function setStatusText(s) { if (statusEl) { statusEl.textContent = s || ''; } }

	function api(path, opts) {
		opts = opts || {};
		opts.headers = Object.assign({
			'Content-Type': 'application/json',
			'X-WP-Nonce': pkwyMuxStream.nonce
		}, opts.headers || {});
		return fetch(pkwyMuxStream.restRoot.replace(/\/$/, '') + path, opts).then(function (r) {
			return r.json().then(function (j) {
				if (!r.ok) { throw new Error((j && j.message) ? j.message : 'HTTP ' + r.status); }
				return j;
			});
		});
	}

	// The mux-uploader web component keeps its <input type="file"> inside the
	// shadow DOM, so we cannot read it. The reliable capture point is the
	// `uploadstart` event, whose detail carries the real File object. We
	// record it here and pass it to /attach when the upload completes.
	var pickedFileName = '';

	uploader.addEventListener('uploadstart', function (e) {
		setStatusText(pkwyMuxStream.i18n.uploading);

		var fname = '';
		if (e && e.detail && e.detail.file && e.detail.file.name) {
			fname = e.detail.file.name;
		} else if (uploader.upload && uploader.upload.file && uploader.upload.file.name) {
			fname = uploader.upload.file.name;
		} else if (uploader.upChunk && uploader.upChunk.file && uploader.upChunk.file.name) {
			// older property name, just in case.
			fname = uploader.upChunk.file.name;
		}
		if (fname) {
			pickedFileName = fname;
			// Paint the captured filename into the read-only display so the
			// user sees it immediately (not just after the next page reload).
			var fnDisplay = document.querySelector('[data-pkwy-mux-filename]');
			if (fnDisplay && (fnDisplay.textContent.trim() === '—' || fnDisplay.textContent.trim() === '')) {
				fnDisplay.textContent = fname;
			}
		}
	});

	// Resolve the upload URL via our REST endpoint. mux-uploader awaits this
	// promise before starting the PUT, so it runs once per upload.
	uploader.endpoint = function () {
		setStatusText(pkwyMuxStream.i18n.preparingUpload);

		return api('/create-upload', {
			method: 'POST',
			body: JSON.stringify({
				post_id: pkwyMuxStream.postId,
				// Filename isn't available yet at this point (no upload has
				// started, no event has fired). We send it later via /attach.
				filename: '',
				title: document.getElementById('title') ? document.getElementById('title').value : ''
			})
		}).then(function (resp) {
			if (resp && resp.post_id && resp.post_id !== pkwyMuxStream.postId) {
				pkwyMuxStream.postId = resp.post_id;
				if (window.history && window.history.replaceState) {
					var url = new URL(window.location.href);
					url.searchParams.set('post', String(resp.post_id));
					url.searchParams.set('action', 'edit');
					window.history.replaceState({}, '', url.toString());
				}
			}
			return resp.url;
		}).catch(function (err) {
			setStatusText(pkwyMuxStream.i18n.startError + ' ' + err.message);
			throw err;
		});
	};

	uploader.addEventListener('uploadstart', function () {
		setStatusText(pkwyMuxStream.i18n.uploading);
		// Once upload starts, mux-uploader has wired up an upchunk instance
		// internally — that's our most reliable read of the original file.
		try {
			if (!pickedFileName) {
				if (uploader.upChunk && uploader.upChunk.file && uploader.upChunk.file.name) {
					pickedFileName = uploader.upChunk.file.name;
				} else if (uploader._upchunkInstance && uploader._upchunkInstance.file) {
					pickedFileName = uploader._upchunkInstance.file.name;
				}
			}
		} catch (e) {}
		// Mirror it into the editable meta-box field so the user sees it
		// before the post is saved.
		var fnInput = document.getElementById('pkwy_mux_filename');
		if (fnInput && pickedFileName && !fnInput.value) {
			fnInput.value = pickedFileName;
		}
	});

	uploader.addEventListener('progress', function (e) {
		if (e && e.detail != null) {
			setStatusText(pkwyMuxStream.i18n.uploading + ' ' + Math.round(e.detail) + '%');
		}
	});

	uploader.addEventListener('success', function () {
		setStatusText(pkwyMuxStream.i18n.processing);
		// Last-chance read of the file name, in case neither endpoint() nor
		// uploadstart caught it.
		if (!pickedFileName) {
			try {
				if (uploader.upChunk && uploader.upChunk.file && uploader.upChunk.file.name) {
					pickedFileName = uploader.upChunk.file.name;
				} else {
					var input = uploader.querySelector('input[type=file]');
					if (input && input.files && input.files[0]) { pickedFileName = input.files[0].name; }
				}
			} catch (e) {}
		}
		api('/attach', {
			method: 'POST',
			body: JSON.stringify({
				post_id:  pkwyMuxStream.postId,
				filename: pickedFileName || ''
			})
		}).catch(function () { /* non-fatal */ });
		startPolling();
	});

	uploader.addEventListener('uploaderror', function (e) {
		var msg = (e && e.detail && e.detail.message) ? e.detail.message : '';
		setStatusText(pkwyMuxStream.i18n.errored + ' ' + msg);
	});

	function startPolling() {
		if (pollTimer) { return; }
		pollTimer = setInterval(function () {
			api('/stream/' + pkwyMuxStream.postId).then(function (info) {
				if (statusPill) {
					statusPill.textContent = info.status || '';
					statusPill.className = 'pkwy-mux-pill pkwy-mux-pill--' + (info.status || 'none');
				}
				if (typeEl) { typeEl.textContent = info.media_type ? capitalize(info.media_type) : '—'; }
				if (resEl)  { resEl.textContent = info.max_resolution || '—'; }
				if (pbEl)   { pbEl.textContent = info.playback_id || '—'; }
				if (asEl)   { asEl.textContent = info.asset_id || '—'; }
				if (fnEl && info.filename) { fnEl.textContent = info.filename; }
				if (durEl && info.duration > 0) {
					var m = Math.floor(info.duration / 60);
					var s = Math.floor(info.duration - m * 60);
					durEl.textContent = m + ':' + (s < 10 ? '0' : '') + s;
				}

				if (info.status === 'ready') {
					setStatusText(pkwyMuxStream.i18n.ready);
					injectPreview(info);
					stopPolling();
				} else if (info.status === 'errored') {
					setStatusText(pkwyMuxStream.i18n.errored + ' ' + (info.error || ''));
					stopPolling();
				}
			}).catch(function () { /* swallow — keep polling */ });
		}, 4000);
	}

	function stopPolling() {
		if (pollTimer) {
			clearInterval(pollTimer);
			pollTimer = null;
		}
	}

	function injectPreview(info) {
		if (!info.playback_id) { return; }
		var existing = previewWrap || document.querySelector('.pkwy-mux-preview');
		var html =
			'<mux-player ' +
				'playback-id="' + info.playback_id + '" ' +
				'stream-type="on-demand" ' +
				(info.media_type === 'audio' ? 'audio ' : '') +
				'style="width:100%;aspect-ratio:' + (info.aspect_ratio || (info.media_type === 'audio' ? 'auto' : '16/9')) + ';">' +
			'</mux-player>';
		if (existing) {
			existing.innerHTML = html;
		} else {
			var wrap = document.createElement('div');
			wrap.className = 'pkwy-mux-preview';
			wrap.innerHTML = html;
			var meta = document.querySelector('.pkwy-mux-meta');
			if (meta) { meta.insertBefore(wrap, meta.firstChild); }
		}
	}

	function capitalize(s) {
		return s.charAt(0).toUpperCase() + s.slice(1);
	}

	// If we land on a stream that's still preparing (e.g. tab was closed
	// before processing finished), resume polling on page load.
	(function resumeIfNeeded() {
		var s = statusPill ? statusPill.textContent.trim() : '';
		if (s === 'waiting' || s === 'asset_created' || s === 'preparing') {
			startPolling();
		}
	}());

	// -------------------------------------------------------------------------
	// Copy buttons.
	//
	// Uses the async Clipboard API where available, with a textarea+execCommand
	// fallback for older browsers. The feedback line below the meta box
	// receives the success / failure message.
	// -------------------------------------------------------------------------
	var feedbackEl = document.querySelector('[data-pkwy-mux-feedback]');

	function flashFeedback(msg, isError) {
		if (!feedbackEl) { return; }
		feedbackEl.textContent = msg || '';
		feedbackEl.className = 'pkwy-mux-feedback' + (isError ? ' pkwy-mux-feedback--error' : ' pkwy-mux-feedback--ok');
		// Auto-clear after a couple seconds so the line doesn't accumulate.
		clearTimeout(flashFeedback._t);
		flashFeedback._t = setTimeout(function () {
			feedbackEl.textContent = '';
			feedbackEl.className = 'pkwy-mux-feedback';
		}, 2500);
	}

	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}
		// execCommand fallback.
		return new Promise(function (resolve, reject) {
			try {
				var ta = document.createElement('textarea');
				ta.value = text;
				ta.setAttribute('readonly', '');
				ta.style.position = 'fixed';
				ta.style.top = '-1000px';
				document.body.appendChild(ta);
				ta.select();
				var ok = document.execCommand('copy');
				document.body.removeChild(ta);
				if (ok) { resolve(); } else { reject(new Error('execCommand returned false')); }
			} catch (e) { reject(e); }
		});
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('[data-pkwy-mux-copy]') : null;
		if (!btn) { return; }
		e.preventDefault();
		var text = btn.getAttribute('data-pkwy-mux-copy') || '';
		if (!text) { return; }
		copyText(text).then(function () {
			flashFeedback(pkwyMuxStream.i18n.copied, false);
		}).catch(function () {
			flashFeedback(pkwyMuxStream.i18n.copyFailed, true);
		});
	});

	// -------------------------------------------------------------------------
	// Delete-on-Mux confirm gate.
	// -------------------------------------------------------------------------
	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('[data-pkwy-mux-confirm-delete]') : null;
		if (!btn) { return; }
		if (!window.confirm(pkwyMuxStream.i18n.confirmDelete)) {
			e.preventDefault();
		}
	});

	// -------------------------------------------------------------------------
	// Generate captions button.
	// -------------------------------------------------------------------------
	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('[data-pkwy-mux-generate-captions]') : null;
		if (!btn) { return; }
		e.preventDefault();
		var pid = parseInt(btn.getAttribute('data-pkwy-mux-post-id'), 10) || pkwyMuxStream.postId;
		btn.disabled = true;
		btn.textContent = pkwyMuxStream.i18n.captionsRequesting || 'Requesting…';
		api('/stream/' + pid + '/captions', {
			method: 'POST',
			body: '{}' // the server picks the language (pkwy_mux_caption_language)
		}).then(function (resp) {
			flashFeedback(
				resp && resp.note === 'already-exists'
					? (pkwyMuxStream.i18n.captionsAlready || 'Captions already exist for this asset.')
					: (pkwyMuxStream.i18n.captionsRequested || 'Captions requested. Mux will generate them in the next minute or two.'),
				false
			);
			btn.textContent = pkwyMuxStream.i18n.captionsRequested || 'Captions requested';
			// Re-fetch tracks via /stream/{id} every 10s for ~3 minutes so the
			// badge updates without a manual reload.
			startCaptionsPoll(pid);
		}).catch(function (err) {
			flashFeedback(err.message || (pkwyMuxStream.i18n.captionsFailed || 'Captions request failed.'), true);
			btn.disabled = false;
		});
	});

	function startCaptionsPoll(pid) {
		// Poll for ~3 minutes (18 × 10s). In practice Mux returns within
		// 30–90s, so we'll usually flip the badge in the first 1–2 polls
		// (especially since the webhook handler now refreshes server-side
		// on track.ready).
		var tries = 0;
		var iv = setInterval(function () {
			if (++tries > 18) { clearInterval(iv); return; }
			api('/stream/' + pid).then(function (info) {
				applyFeatureUpdates(info);
				if (info && info.has_captions) {
					clearInterval(iv);
				}
			}).catch(function () {});
		}, 10000);
	}

	function startRenditionsPoll(pid) {
		var tries = 0;
		var iv = setInterval(function () {
			if (++tries > 24) { clearInterval(iv); return; }
			api('/stream/' + pid).then(function (info) {
				applyFeatureUpdates(info);
				if (info && info.static_renditions_status === 'ready') {
					clearInterval(iv);
				}
				if (info && info.static_renditions_status === 'errored') {
					clearInterval(iv);
				}
			}).catch(function () {});
		}, 10000);
	}

	// Patch the captions / download badges + the download link directly
	// from a /stream/{id} response so editors don't have to refresh.
	function applyFeatureUpdates(info) {
		if (!info) { return; }

		// Captions feature block.
		var captionsHead = document.querySelector('.pkwy-mux-feature .pkwy-mux-feature-head strong');
		// Find by walking — there are two .pkwy-mux-feature blocks.
		var features = document.querySelectorAll('.pkwy-mux-feature');
		Array.prototype.forEach.call(features, function (feat) {
			var head = feat.querySelector('.pkwy-mux-feature-head');
			if (!head) { return; }
			var label = (head.querySelector('strong') || {}).textContent || '';
			var pill  = head.querySelector('.pkwy-mux-pill');
			if (!pill) { return; }

			if (/captions/i.test(label)) {
				if (info.has_captions) {
					pill.className = 'pkwy-mux-pill pkwy-mux-pill--ready';
					pill.textContent = (pkwyMuxStream.i18n.captionsAvailable || 'Available');
					var btn = feat.querySelector('[data-pkwy-mux-generate-captions]');
					if (btn) { btn.style.display = 'none'; }
				}
			} else if (/download/i.test(label)) {
				var s = (info.static_renditions_status || '').toLowerCase();
				if (s === 'ready') {
					pill.className = 'pkwy-mux-pill pkwy-mux-pill--ready';
					pill.textContent = (pkwyMuxStream.i18n.downloadReady || 'Ready');
				} else if (s === 'preparing') {
					pill.className = 'pkwy-mux-pill pkwy-mux-pill--preparing';
					pill.textContent = (pkwyMuxStream.i18n.downloadPreparing || 'Preparing');
				} else if (s === 'errored') {
					pill.className = 'pkwy-mux-pill pkwy-mux-pill--errored';
					pill.textContent = (pkwyMuxStream.i18n.downloadErrored || 'Errored');
				}
			}
		});
	}

	// -------------------------------------------------------------------------
	// Thumbnail picker.
	//
	// Reads the current time from the inline <mux-player> when the user
	// clicks "Use current frame", persists time/fit/animated to the
	// /thumbnail REST endpoint, and refreshes the preview <img> with the
	// URL Mux returned. The Mux Image API serves the thumbnail on demand,
	// so the preview updates immediately — no waiting on Mux to render.
	// -------------------------------------------------------------------------
	function thumbPanel() { return document.querySelector('[data-pkwy-mux-thumbnail-panel]'); }

	function postThumbnail(payload) {
		var panel = thumbPanel();
		if (!panel) { return Promise.reject(new Error('no panel')); }
		var pid = parseInt(panel.getAttribute('data-pkwy-mux-post-id'), 10) || pkwyMuxStream.postId;
		return api('/stream/' + pid + '/thumbnail', {
			method: 'POST',
			body: JSON.stringify(payload || {})
		}).then(function (resp) {
			if (resp && resp.preview_url) {
				var img = panel.querySelector('[data-pkwy-mux-thumb-preview]');
				if (img) {
					// Cache-bust so the same time= URL refreshes when fit
					// or animated flags change.
					var bust = '&_t=' + Date.now();
					img.setAttribute('src', resp.preview_url + (resp.preview_url.indexOf('?') === -1 ? '?' : '') + bust);
				}
				var t = panel.querySelector('[data-pkwy-mux-thumb-time]');
				if (t && typeof resp.time === 'number') { t.value = String(resp.time); }
			}
			return resp;
		});
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('[data-pkwy-mux-thumb-capture]') : null;
		if (!btn) { return; }
		e.preventDefault();
		var panel = thumbPanel();
		if (!panel) { return; }
		var player = document.querySelector('.pkwy-mux-preview mux-player');
		if (!player) {
			flashFeedback(pkwyMuxStream.i18n.thumbNoPlayer || 'Player not ready yet.', true);
			return;
		}
		var t = (typeof player.currentTime === 'number') ? player.currentTime : 0;
		btn.disabled = true;
		postThumbnail({ time: t }).then(function () {
			flashFeedback(pkwyMuxStream.i18n.thumbCaptured || 'Thumbnail updated.', false);
		}).catch(function (err) {
			flashFeedback(err.message || (pkwyMuxStream.i18n.thumbFailed || 'Failed to update thumbnail.'), true);
		}).then(function () { btn.disabled = false; });
	});

	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('[data-pkwy-mux-thumb-reset]') : null;
		if (!btn) { return; }
		e.preventDefault();
		btn.disabled = true;
		postThumbnail({ time: 0 }).then(function () {
			flashFeedback(pkwyMuxStream.i18n.thumbReset || 'Reset to first frame.', false);
		}).catch(function (err) {
			flashFeedback(err.message || 'Failed.', true);
		}).then(function () { btn.disabled = false; });
	});

	document.addEventListener('change', function (e) {
		// Time field, fit select, animated checkbox — any of them save the
		// new state and refresh the preview.
		if (e.target.matches && e.target.matches('[data-pkwy-mux-thumb-time]')) {
			var t = parseFloat(e.target.value);
			if (isNaN(t) || t < 0) { t = 0; }
			postThumbnail({ time: t }).catch(function (err) {
				flashFeedback(err.message || 'Failed.', true);
			});
		}
		if (e.target.matches && e.target.matches('[data-pkwy-mux-thumb-fit]')) {
			postThumbnail({ fit_mode: e.target.value }).catch(function (err) {
				flashFeedback(err.message || 'Failed.', true);
			});
		}
		if (e.target.matches && e.target.matches('[data-pkwy-mux-thumb-animated]')) {
			postThumbnail({ animated: !!e.target.checked }).catch(function (err) {
				flashFeedback(err.message || 'Failed.', true);
			});
		}
	});

	// -------------------------------------------------------------------------
	// Allow-download toggle.
	// -------------------------------------------------------------------------
	document.addEventListener('change', function (e) {
		var box = e.target.closest ? e.target.closest('[data-pkwy-mux-download-toggle]') : null;
		if (!box) { return; }
		var pid = parseInt(box.getAttribute('data-pkwy-mux-post-id'), 10) || pkwyMuxStream.postId;
		var enabled = !!box.checked;
		box.disabled = true;
		api('/stream/' + pid + '/mp4-support', {
			method: 'POST',
			body: JSON.stringify({ enabled: enabled })
		}).then(function () {
			flashFeedback(
				enabled
					? (pkwyMuxStream.i18n.downloadEnabled || 'Download requested. Mux is generating renditions.')
					: (pkwyMuxStream.i18n.downloadDisabled || 'Download disabled.'),
				false
			);
			if (enabled) { startRenditionsPoll(pid); }
		}).catch(function (err) {
			flashFeedback(err.message || 'Failed to update.', true);
			box.checked = !enabled; // revert
		}).then(function () {
			box.disabled = false;
		});
	});

}());
