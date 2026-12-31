/* global pkwyMuxSettings */
(function ($) {
	'use strict';

	$(document).on('click', '.pkwy-mux-copy', function () {
		var sel = $(this).data('target');
		var $tgt = $(sel).first();
		if (!$tgt.length) { return; }
		var text = $tgt.text();
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text);
		} else {
			var ta = document.createElement('textarea');
			ta.value = text;
			document.body.appendChild(ta);
			ta.select();
			try { document.execCommand('copy'); } catch (e) {}
			document.body.removeChild(ta);
		}
		var $btn = $(this).text('✓ ' + $(this).text());
		setTimeout(function () { $btn.text($btn.text().replace('✓ ', '')); }, 1500);
	});

	$(document).on('click', '.pkwy-mux-test-conn', function () {
		var $btn = $(this);
		var $out = $('.pkwy-mux-test-result');
		$out.removeClass('pkwy-ok pkwy-fail').text(pkwyMuxSettings.i18n.testing);
		$btn.prop('disabled', true);

		$.post(pkwyMuxSettings.ajaxUrl, {
			action: 'pkwy_mux_test_connection',
			nonce: pkwyMuxSettings.nonce
		}).done(function (resp) {
			if (resp && resp.success) {
				$out.addClass('pkwy-ok').text(pkwyMuxSettings.i18n.ok + ' — ' + resp.data.message);
			} else {
				var d = (resp && resp.data) ? resp.data : {};
				var line = pkwyMuxSettings.i18n.fail + ' — ' + (d.message || '?');
				if (d.status) { line += ' (HTTP ' + d.status + ')'; }
				$out.addClass('pkwy-fail').text(line);
				if (d.hint) {
					$out.append('<br><small style="font-weight:400;display:block;margin-top:4px;max-width:600px;line-height:1.4;">' + d.hint + '</small>');
				}
			}
		}).fail(function () {
			$out.addClass('pkwy-fail').text(pkwyMuxSettings.i18n.fail);
		}).always(function () {
			$btn.prop('disabled', false);
		});
	});

}(jQuery));
