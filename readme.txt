=== PKWY MUX ===
Contributors: parkwaydigital
Tags: mux, video, audio, salient, wpbakery, hls
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 0.14.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Salient-native MUX video and audio integration. Direct upload from the dashboard, native &lt;mux-player&gt; rendering, deep WPBakery / Salient hooks.

== Description ==

PKWY MUX adds a Stream custom post type, lets editors upload video and audio files directly from the WordPress dashboard to MUX (no proxy, no third-party uploader), and renders the result using MUX's official `<mux-player>` web component.

The plugin is built specifically for sites running the Salient theme:

* Extends Salient's WPBakery `vc_row`, `full_width_section`, and `nectar_video_lightbox` elements with a "MUX Stream" picker — editors keep using the elements they know.
* Page Header background videos can be a Stream via an ACF Pro `post_object` field.
* Nectar Slider slide-level video backgrounds can be a Stream via post-meta.
* `<mux-player>` chrome inherits Salient's accent color automatically.
* Audio-only streams (WAV, MP3, FLAC, etc.) render with `<mux-player audio>` — no black viewport, audio-style controls.

== Features ==

* Stream and Stream Playlist custom post types (with shared categories and tags)
* Direct upload to MUX via `@mux/mux-uploader` web component
* Webhook receiver with HMAC-SHA256 signature verification
* 5-minute cron polling fallback for missed webhooks
* Two shortcodes: `[pkwy_mux]`, `[pkwy_mux_playlist]`
* WPBakery element `pkwy_mux_stream` with five display modes
* Three Salient elements extended via `vc_add_param()`
* Status filter, "Sync now" row action, and "Sync all pending" admin tool
* Diagnostics tab with recent webhook event log

== Requirements ==

* WordPress 6.4+
* PHP 8.1+
* Advanced Custom Fields Pro (hard dependency)
* Salient theme (soft dependency — Salient extensions become no-ops without it)
* WPBakery Page Builder (soft dependency — VC element won't register without it)
* MUX account with API token + webhook signing secret

== Installation ==

1. Upload `pkwy-mux.zip` via Plugins → Add New → Upload Plugin (recommended), or copy the `pkwy-mux/` folder into `/wp-content/plugins/`.
2. Activate the plugin.
3. Go to **Streams → Settings** and enter your MUX Token ID, Token Secret, Mux Data env key (optional), and webhook signing secret.
4. In your MUX dashboard, create a webhook endpoint pointing at the URL shown on the settings page. Subscribe to at least `video.upload.*` and `video.asset.*` events.
5. Go to **Streams → Add New** and drop a file into the uploader.

== Shortcodes ==

`[pkwy_mux id="123"]`
`[pkwy_mux id="my-stream-slug" display="audio"]`
`[pkwy_mux id="123" display="salient_lightbox" play_button_style="play_button_2"]`
`[pkwy_mux_playlist id="789" layout="grid" columns="3"]`

Display modes: `auto`, `video`, `audio`, `salient_lightbox`, `inline_self_hosted`.

== Frequently Asked Questions ==

= Will WAV files work? =

Yes. MUX accepts WAV (and MP3, FLAC, M4A, AAC, OGG) as audio-only ingest. The plugin detects audio-only assets via the `video.asset.ready` webhook (`max_stored_resolution = audio-only`) and renders them with `<mux-player audio>` chrome — no black video viewport.

= What happens if I don't set up webhooks? =

A 5-minute WP-Cron poll catches up. You can also click "Sync all pending" on the Streams admin page to refresh statuses on demand.

= Can I use a Stream as a row's background video without Salient's "Video Background" toggle on? =

Yes. The plugin auto-injects the wrapper if Salient didn't render one.

= Are audio streams allowed as page/row backgrounds? =

No. Background audio is generally bad UX, so audio streams are blocked from background contexts with an editor-only inline notice.

== Changelog ==

= 0.14.1 =
* Fix: permanently deleting a stream no longer deletes its MUX video while another stream, even one in the trash, still uses it. The video goes when the last stream using it does.
* Fix: "Delete asset on Mux" refuses, and names the other streams, when the video is shared.
* Fix: webhook events are matched by the video's own ID, not the post number, so an upload on a staging copy that uses the same MUX account can no longer replace a video on the live site.
* Fix: deleting a replaced video at MUX no longer marks the stream's new video as failed.
* Fix: captions events from MUX now reach their stream, so caption status updates without a manual sync.

= 0.14.0 =
* Add: filters and actions for players, posters, lightboxes, background videos, playlists, transcripts, templates, post types, uploads and captions, usable from a theme's functions.php or another plugin. The full list with examples is in HOOKS.md.
* Add: seven rendering functions a site can replace by declaring its own, such as `pkwy_mux_render_player()`.
* Add: `pkwy_mux_stream_ready`, `pkwy_mux_stream_errored` and `pkwy_mux_stream_deleted` actions, each run once per change.
* Add: browser events `pkwy-mux:ready`, `pkwy-mux:background-attached` and `pkwy-mux:carousel-change`.
* Fix: a stream no longer shows as ready when MUX sends an update while it is still encoding.
* Fix: the stream archive shows a stream's custom poster when it has one, as the player does.
* Fix: a random background pool that starts with an audio stream shows the first video's poster, not a broken image.
* Fix: generated captions in a language other than English are no longer named "English".

= 0.13.6 =
* Add: the plugin updates itself from its GitHub releases. Only releases signed by Parkway Digital are installed. To opt a site out, add `define( 'PKWY_MUX_NO_AUTO_UPDATE', true );` to wp-config.php.
* Add: the Background Randomizer is built in. The separate "PKWY MUX Background Randomizer" plugin can be deactivated and deleted; rows keep their streams. While it is active, the built-in copy stays off.
* Add: Settings, Behavior, "Transcript heading" turns the visible heading above an opened transcript on or off. On by default.
* Fix: changing a stream's video, captions, thumbnail or downloads, syncing it, or deleting its MUX asset now requires permission to edit that stream, not just to upload files.
* Fix: hidden streams no longer appear in public REST API lists and searches.
* Fix: refused webhook requests share one log row, so junk cannot push real events out of the log.
* Fix: the webhook URL no longer shows the plugin version, whether a secret is set, or the event count.

= 0.13.4 and 0.13.5 =
* Fix: background video in Chrome and other Chromium browsers. They report native HLS support they do not have; HLS.js is now used everywhere except Safari and iOS.
* Change: mux-player (3.13.0) and HLS.js (1.5) are served from the plugin instead of a CDN.
* Change: pages with only a background video or carousel no longer load the mux-player bundle.
* Change: stream dropdown lists are built only in the page builder, not on every front-end request.
* Change: background sync stops re-checking streams left untouched for 7 days.

= 0.13.3 =
* Add: `vc_section` support. WPBakery's native section wrapper (the outer container that holds 1+ `vc_row`s) now gets the same "MUX Stream Background" and "MUX Background Max Resolution" picker pair that vc_row and full_width_section have. The fields land on the General tab next to WPBakery's existing `video_bg` / `video_bg_url` (YouTube) inputs.
* Add: front-end injector handles `<section class="vc_section">` in addition to the existing `<div class="vc_row">` / `<div class="full-width-section">` patterns. The opening `<section>` tag gets a `pkwy-mux-has-bg` marker class so our CSS can establish position:relative + overflow:hidden + z-index ordering (vc_section's default CSS doesn't include a positioning context, so the marker class is what makes the absolutely-positioned video behave inside it).
* Internal: `resolve_video_group()` now distinguishes "param exists but has no group" (vc_section's `video_bg` case → General tab, group `''`) from "no matching param found" (older Salient builds → fallback to literal "Background"). Previous logic conflated those two and would have put vc_section's picker on a phantom Background tab.

= 0.13.2 =
* Polish: chrome-style transcript trigger now matches the audio player's chrome exactly. Pure black `#000` background and white `#fff` text/icon (sampled from the live mux-player audio control bar), 3px border-radius (matching the play button's radius), hover and expanded states use the player's accent color (`var(--mux-accent, #1CB0A2)`) so the trigger reads as part of the same control family. Light-grey "tinted" v0.13.1 styling replaced.

= 0.13.1 =
* Add: chrome-style transcript trigger. New `style="chrome"` attribute on the [pkwy_mux_transcript] shortcode (and matching dropdown on the WPBakery element) renders a small CC-icon pill button instead of the default text link. Designed to sit directly under an audio player and read as part of the player's chrome — right-aligned, subtle gray pill, uppercase "TRANSCRIPT" label with letter-spacing, hover and expanded states. Inline SVG CC icon, no external image. Default remains `style="link"` (the v0.13.0 text-link UX) so existing pages don't change.
* For audio-stream pages: replace `[pkwy_mux_transcript id="X"]` with `[pkwy_mux_transcript id="X" style="chrome"]` to get the integrated look.
* Internal: chrome-style buttons keep the visible text minimal ("Transcript") and put the full descriptive copy ("View transcript for {title} ({duration})") into `aria-label` so screen readers still get the rich context.

= 0.13.0 =
* Add: **Stream Transcripts**. New ACF field "Transcript (HTML)" on each Stream post — a full WYSIWYG editor for the audio script in its own dedicated meta box. Required for WCAG 1.2.1 ("provide an alternative for time-based media") on the audio tour use case.
* Add: new shortcode `[pkwy_mux_transcript id="…"]` and matching WPBakery element "PKWY MUX Transcript" (Media category). Renders a small "View transcript for &ldquo;Title&rdquo; (M:SS)" link that expands an inline accessible region with the transcript HTML. A "Close transcript" button at the bottom collapses it again.
* Add: keyboard / screen-reader friendly. Toggle is a real `<button>` with `aria-expanded` + `aria-controls`. Panel is `role="region"` with `aria-label`. Focus moves into the panel on open, returns to the opener on close. Custom-button + ARIA implementation (NOT `<details>`) so the close affordance can live at the end of the expanded text.
* Add: print stylesheet auto-expands transcripts and hides the toggle / close buttons — printed pages always include the script regardless of click state.
* Add: shortcode attributes — `id` (stream post ID or slug), `link_text` (override the auto-decorated link copy verbatim), `class` (extra wrapper class). Multiple instances per page supported via per-request unique DOM IDs (`pkwy-mux-transcript-{post}-{counter}`).
* Add: editor-only fallback. If a `[pkwy_mux_transcript]` points at a stream that has no transcript filled in, logged-in editors with `edit_posts` capability see an italic "no transcript set" note; visitors see nothing.
* Internal: `Transcript::get_transcript_html()` runs editor input through `wp_kses_post()` and detects "empty in spirit" content (TinyMCE's `<p></p>` save-without-typing case) so an opened-but-empty editor doesn't surface a phantom toggle on the front-end.

= 0.12.1 =
* Fix: the "Stream Visibility → Hidden" toggle now actually does something. The ACF field had been pure decoration since v0.1 — its instructions promised "excluded from the public archive and search results," but no query-filtering code existed. Now wired up via a `pre_get_posts` filter that drops hidden streams from the Stream archive, taxonomy archives (Stream Categories, Stream Tags), search results, and feeds. Admin / REST queries are untouched (the list table needs to manage hidden streams; the editor needs the full set). Direct URL access to a hidden stream still works — matches YouTube "unlisted" semantics and honors the field's "It can still be embedded by ID/slug" promise.
* Add: "Hidden?" column on the Stream list table after MUX Status — a green "Public" pill for normal streams, a red "Hidden" pill for excluded ones. Editors can see at a glance which streams are off the public archive.

= 0.12.0 =
* Add: **Hover-to-preview on archive cards**. When a stream has the "Animated preview" toggle enabled in its Thumbnail picker, the Stream archive grid (and the Stream Playlist archive when the first stream has it enabled) emits both the still WebP URL and the animated WebP URL on its `.pkwy-mux-archive-item__thumb` div. Public JS swaps the background-image on `mouseenter` (pre-warming the animated source so the swap is instant) and back on `mouseleave`. Touch devices get a delegated `touchstart` swap so tap-and-hold still triggers the preview.
* Add: **Quality tier mismatch admin notice**. Mux pins each asset's pricing tier (basic / plus / premium) at upload time and can't change it in place — so when you swap the site-wide default in Settings, existing assets quietly accrue cost at the wrong rate. The notice surfaces the count of mismatches with a per-tier breakdown ("8 on Plus, 2 on Premium"), shown only on the Stream list / edit screens and the plugin Settings page. Dismissible per-user, scoped to the current default — change the default and the notice re-arms automatically.
* Internal: new `CPT_Stream::quality_mismatch_summary()` helper returns `[ default, count, by_tier, sample_id ]`. New `pkwy_mux_dismiss_quality_notice` admin_post handler stores the dismissal in user-meta keyed by tier.

= 0.11.0 =
* Add: **Thumbnail picker** on the Stream edit screen. Scrub the inline `<mux-player>` to a frame, click "Use current frame" — the time, fit mode, and animated-preview flag persist as postmeta and the live preview tile refreshes via Mux's Image API. Manual time-in-seconds input + fit-mode dropdown (preserve / smartcrop / crop / pad / stretch) + "Animated preview (5 s loop)" checkbox + "Reset to first frame" button. Hidden for audio-only streams.
* Add: every poster URL across the plugin now consults the per-stream thumbnail meta — page-header backgrounds, WPBakery row backgrounds, the Stream archive grid, the Stream Playlist archive grid, and the inline player. Implemented via a single `Render::mux_thumbnail_url($playback_id, $args)` helper that takes width / height / time / fit_mode / animated / end / fps and reads the per-stream defaults via `Render::stream_thumb_time()`, `stream_thumb_fit()`, `stream_thumb_animated()`. One source of truth, four call sites updated.
* Add: REST endpoint `POST /pkwy-mux/v1/stream/{id}/thumbnail` (capability-gated to `upload_files`) accepts `time`, `fit_mode`, and `animated` and returns the new preview URL — the Mux Image API serves the thumbnail on demand, so the preview updates immediately without any Mux re-encoding.
* Internal: three new postmeta keys — `_pkwy_mux_thumbnail_time` (seconds, float), `_pkwy_mux_thumbnail_fit` (string), `_pkwy_mux_thumbnail_animated` ('1' / ''). All optional; defaults preserve the time=0 + Mux-default-fit behavior from earlier versions.

= 0.10.0 =
* Add: **Salient Portfolio CPT integration**. New "PKWY MUX Stream (popup video)" metabox on each `portfolio` post, with the same dropdown of all Streams used elsewhere (sorted by title, status + audio tag in the label). New "MUX Stream" column on the Portfolio list table.
* Add: front-end override of Salient's `nectar_portfolio_video_popup_link()` helper. When the portfolio post has a Stream attached, the project's "Watch Video" lightbox plays it through `<mux-player>` via Salient's existing Magnific Popup chrome — no extra UI, no theme changes. When no Stream is attached, the helper falls through to a faithful copy of Salient's original YouTube / Vimeo / MP4 logic so non-MUX portfolios keep working unchanged.
* Add: load-order safety check. Salient declares its helper inside `if ( ! function_exists() )`. We try to declare ours first by `require_once`-ing portfolio-popup-fn.php at file-include time. If Salient won the race anyway (it was active before pkwy-mux), the integration shows an admin notice on the Portfolio admin pages explaining the situation and what to do. The metabox keeps recording the editor's selection regardless.
* Internal: new `class-portfolio.php` (admin UI) + `portfolio-popup-fn.php` (global override). The override uses `\PKWY_MUX\Render::stream($id, ['display' => 'salient_lightbox'])` so the rendered markup is identical to the Lightbox display mode used by the VC element and shortcode.

= 0.9.0 =
* Add: optional **mux/mux-php SDK delegation**. Ship a `composer.json` declaring `mux/mux-php ^4.4` as a dependency. When `vendor/autoload.php` exists (i.e. the user has run `composer install`), `Mux_Client` delegates `create_direct_upload`, `get_upload`, `get_asset`, `delete_asset`, `create_generated_captions_track`, and `set_mp4_support` to the official SDK. When vendor/ doesn't exist, the hand-rolled `wp_remote_request` path runs unchanged — the plugin works either way.
* Add: SDK presence + version surfaced on the Diagnostics tab as a "loaded" / "not installed" pill.
* Add: a runtime constant `PKWY_MUX_SDK_AVAILABLE` (true when the SDK class loader sees `MuxPhp\Api\AssetsApi`).
* Internal: any `MuxPhp\ApiException` thrown by the SDK is converted into a `WP_Error` matching the existing shape (`status` + `body` on the error data), so callers and the diagnostic UI don't need a separate code path. Webhook signature verification still uses our HMAC implementation — no change to the verify path.
* To opt in: from a shell on your server, `cd` into `wp-content/plugins/pkwy-mux/` and run `composer install`. Reload any settings page and confirm the **Mux PHP SDK** row on the Diagnostics tab now reads "loaded". To revert, delete the `vendor/` folder.

= 0.8.1 =
* Add: webhook handler now routes Mux's track + static-rendition lifecycle events:
  - `video.asset.track.created|ready|errored|deleted` → re-pulls the asset from Mux's API and refreshes the cached `tracks[]` JSON. The editor view's "Captions: Available" badge flips live without a manual refresh.
  - `video.asset.static_renditions.preparing|ready|errored|deleted` → mirrors the rendition status onto `_pkwy_mux_static_renditions_status` postmeta. The editor view's "Allow download" pill flips Off → Requested → Preparing → Ready as Mux progresses.
  - `video.asset.updated` → applies the full asset object (no separate API call).
* Add: `/wp-json/pkwy-mux/v1/stream/{id}` now returns `tracks[]` and a derived `has_captions` boolean so the JS can repaint badges directly without parsing JSON in the browser.
* Add: when the editor clicks "Generate captions" or "Allow download", the JS now polls `/stream/{id}` every 10s for up to ~3 minutes (captions) or ~4 minutes (renditions) and patches the badges + hides the Generate button as soon as Mux finishes. Stops polling on success / error.
* Internal: new `Webhook_Handler::refresh_asset_into_post()` helper that round-trips through `Mux_Client::get_asset()` and `apply_asset_ready()` — the same path the 5-minute cron uses, kept identical so behavior matches whether the trigger was a webhook or a poll.

= 0.8.0 =
* Add: **Carousel layout** for `[pkwy_mux_playlist layout="carousel"]`. Pure CSS scroll-snap track + small JS for prev/next buttons, pagination dots, and arrow-key / Home / End navigation. No Slick / Swiper / jQuery dependency — works on any theme. Responsive: 1 slide visible on phones, 2 on tablets, 3 on desktop.
* Add: new shortcode attributes for the carousel — `show_arrows="true|false"`, `show_dots="true|false"`, `item_min="280"` (minimum item width hint).
* Internal: prev/next buttons disable at the ends of the track. The active dot updates from `track.scrollLeft` via requestAnimationFrame so manual drag scrolling stays in sync without spamming repaints.

= 0.7.0 =
* Add: **Nectar Slider stream picker**. Each `nectar_slider` slide now gets a "PKWY MUX Stream (background)" metabox in the side column with a dropdown of all published / draft Streams (sorted by title, status + audio tag in the label). Replaces the raw `_nectar_media_pkwy_mux_stream` postmeta editors had to set by hand. Honors the standard `edit_post` capability — no extra role tier needed. The picker also surfaces the chosen stream's status / type / playback ID + a quick-edit link.
* Internal: a new `Background_Video::stream_choices()` static helper centralizes the label-building logic so the same dataset can be reused by the VC element / row-background pickers in a future round.

= 0.6.1 =
* Add: per-stream **Quality tier picker** (Basic / Plus / Premium) on the Stream edit screen, sent to Mux as `new_asset_settings.video_quality` on the direct-upload create call. Locked once an asset exists — Mux can't change the tier of an asset in place, so the only way to switch is to re-upload. Defaults to "Use plugin default" so editors don't need to think about it.
* Add: site-wide **Default video quality tier** dropdown in Settings → General. Applied to every new upload that doesn't have a per-stream override. Defaults to Basic — the right call for ~95% of use cases (free input, free encoding) and the default we recommend for audio-tour content.
* Implementation note: only sends `video_quality` when explicitly chosen. Some Mux accounts default to Plus on the dashboard side; the plugin previously took whatever the account's default was. From 0.6.1 the plugin is authoritative — Basic unless you change it.

= 0.6.0 =
* Add: **Captions panel** on the Stream edit screen. One click triggers Mux's auto-captioning workflow (POST `/video/v1/assets/{id}/tracks` with `text_source=generated_vod`, language `en`). Mux generates the track in the background — typically 30–60 seconds — and the CC button appears on `<mux-player>` automatically once it's in the HLS manifest. Idempotent: clicking again on a stream that already has a generated track returns the existing track instead of creating a duplicate.
* Add: **Allow download toggle** on the Stream edit screen. Calls `PUT /video/v1/assets/{id}/mp4-support` with `mp4_support=standard` (free tier in Mux's pricing model). Once Mux finishes generating the static renditions (state visible as a pill: Off / Requested / Preparing / Ready), the public render layer automatically appends a "Download video" / "Download audio" link below the player. Audio assets serve `audio.m4a`; video assets serve `high.mp4`.
* Add: full `tracks[]` array now persisted as JSON in `_pkwy_mux_tracks` postmeta on every asset.ready event. Used to detect captions availability without a re-query, and primes the editor view for future track-aware UI.
* Add: `_pkwy_mux_mp4_support` and `_pkwy_mux_static_renditions_status` postmeta capture the requested rendition tier and the current Mux processing state. Surface in the meta box and on `/wp-json/pkwy-mux/v1/stream/{id}`.
* Add: two new REST endpoints (capability-gated to `upload_files`):
  - `POST /pkwy-mux/v1/stream/{id}/captions` — triggers auto-generated captions for the asset.
  - `POST /pkwy-mux/v1/stream/{id}/mp4-support` — toggles MP4 static renditions (`{ "enabled": true|false }`).
* Add: in `Mux_Client`, two thin wrappers — `create_generated_captions_track()` and `set_mp4_support()` — keep the client surface small and well-tested.

= 0.5.1 =
* Add: webhook deduplication. Mux delivers webhooks at-least-once, and timeouts on our side or retries on theirs can re-send the same event. We now keep a 200-entry ring buffer of seen event IDs (`pkwy_mux_seen_event_ids` option, autoload off) and short-circuit on a hit so a stuck retry doesn't re-flip status fields, overwrite filenames, or produce phantom log entries. Duplicates are logged as `(dup)` in the diagnostics event log.
* Add: MUX-driven background videos pause when the tab is hidden, and resume when it's visible again. Saves CPU + battery + bandwidth for editors with many tabs open. Only affects videos we attached HLS to (the `data-pkwy-mux-attached` marker), so theme-driven videos are untouched.
* Add: Mux thumbnail URLs now use WebP (`thumbnail.webp?width=...&time=0`) instead of JPEG. Substantially smaller payloads for the same visual quality. WebP support is >99% of browser traffic in 2026.
* Add: permanent-delete hook. When a Stream post is purged from trash (or force-deleted), the plugin calls `DELETE /video/v1/assets/{id}` so we don't leave orphan Mux assets accruing storage charges. Hooked on `before_delete_post`, NOT on `wp_trash_post` — moving to trash is reversible, so we keep the asset on Mux until the trash is actually emptied. 404 from Mux is treated as success (already gone). A non-404 failure surfaces as an admin notice but doesn't block the WP delete.

= 0.5.0 =
* Add: Stream edit screen now exposes a row of action buttons above the status block:
  - **Open in Mux dashboard** — deep link to the asset's page on dashboard.mux.com (uses the env_id captured from your webhooks). Falls back to the dashboard root when the env_id isn't yet known.
  - **Sync now** — pulls fresh state from Mux for this stream (same admin_post handler the row action uses, just exposed prominently on the edit screen).
  - **Delete asset on Mux** — danger-styled action, with a JS confirmation gate. Calls DELETE /video/v1/assets/{id}, then clears the local meta keys (asset_id, playback_id, status, etc.) on success. The Stream post itself is preserved so the editor can re-upload or trash deliberately. 404 from Mux is treated as success (already gone on Mux's side).
* Add: inline **Copy** buttons next to Playback ID, Playback URL, Asset ID, and Shortcode. Uses the async Clipboard API where available (HTTPS / secure context) with a textarea+execCommand fallback. Confirmation appears inline below the meta box.
* Add: **Storage tier** indicator on the meta box. Shows `video_quality` (Basic / Plus / Premium) as a colored chip, with a "Created N days ago" suffix. Both fields are captured from the asset.ready webhook payload (and re-fetched on Sync). Mux applies cold-storage discounts automatically after 30 days, so the age helps editors reason about which assets are accruing the discount.
* Add: webhook handler captures Mux `environment.id` and `environment.name` on the first incoming event, stored in plugin settings. Used to build dashboard deep links.
* Internal: new postmeta keys `_pkwy_mux_video_quality` and `_pkwy_mux_created_at`. New `Plugin::dashboard_asset_url($asset_id)` helper. `Stream_Meta_Box::handle_delete_asset` admin_post handler with full nonce + capability gating.

= 0.4.2 =
* Add: custom Salient-styled templates for the Stream Playlist CPT, mirroring the Stream CPT pages.
  - **Single playlist** (templates/single-pkwy_stream_playlist.php): full-width, sidebar-free. Title section, then a numbered vertical list of every stream in the playlist (each rendered through Render::stream), then post-content body with WPBakery support intact.
  - **Archive playlist** (templates/archive-pkwy_stream_playlist.php): same responsive 3/2/1 grid as the stream archive. Each card shows a poster (featured image, or first stream's MUX thumbnail), an "N streams" badge instead of duration, and a stack icon as the no-thumb fallback.
  - Theme override paths supported (drop the matching file into theme root).

= 0.4.1 =
* Add: min/max resolution control via Mux's playback modifiers (https://www.mux.com/docs/guides/modify-playback-behavior).
  - **Plugin setting**: Settings → General → "Background video max resolution" — global default for all row / full-width-section / page-header backgrounds. Defaults to **1080p**.
  - **Per-row override**: WPBakery row settings → Background tab → "MUX Background Max Resolution" — pick from 270p–2160p, or leave as "Use plugin default".
  - **Inline embeds**: PKWY MUX Stream VC element + [pkwy_mux] shortcode now accept `max_resolution` and `min_resolution` (270p / 360p / 480p / 540p / 720p / 1080p / 1440p / 2160p — Mux's full ladder).
* Implementation: For background <video> elements, the JS appends `?max_resolution=…` (and `?min_resolution=…`) to the HLS playlist URL. For inline <mux-player>, set as `max-resolution` / `min-resolution` HTML attributes (kebab-case, per the Mux Player API).

= 0.4.0 =
* Add: Cost tab in Settings. Calculates a local monthly storage estimate from your stored streams' duration + resolution + media type, applied against Mux's published per-minute rates. Toggle between Basic / Plus / Premium quality tiers. Includes the published Delivery and Input rate tables for reference, the cold-storage discount note (40-60% off after 30/90 days), and a direct link to the Mux dashboard's Billing Breakdown for the actual bill.
* Cost tab is informational only — the estimate is from local data and published rates, not from the Mux billing API. Mux doesn't expose a billing API; the dashboard is authoritative.

= 0.3.6 =
* Fix: WPBakery rows in the stream's post content now honor their "In Container" / "Full Width" Type setting. Previously the body content was wrapped in a custom 900px column, which broke WPBakery's container detection and made every row sprawl edge-to-edge. The single template now wraps the body section in Salient's standard `.container-wrap > .container.main-content > .row > .col.span_12` so WPBakery has the wrapper it expects. Title section uses the same wrapper for alignment. The player keeps its full-width breakout section.

= 0.3.5 =
* Fix: PHP fatal in single-pkwy_stream.php template when calling Render::stream(). Templates run in the global namespace (WP includes them with plain `include`, no namespace inheritance). Now using fully-qualified \PKWY_MUX\Render::stream().
* Add: true full-width single template. Removed Salient's .container constraint from the wrapper. Player now spans up to 1600px (or 900px for audio chrome). Title / excerpt / content stay in a readable 900px max-width column. The page renders edge-to-edge instead of being capped at ~1245px.

= 0.3.4 =
* Fix: hide ::marker bullets on the Stream archive grid items. Themes (Salient included) inject visible ::marker pseudo-elements on <li> regardless of the parent's list-style; we suppress them explicitly with content:none and a few belt-and-suspenders rules.

= 0.3.3 =
* Add: full-width single Stream template (templates/single-pkwy_stream.php). Salient-styled `.container-wrap > .container.main-content > .row > .col.span_12` layout, no sidebar widget area, breadcrumb back to the archive, optional category links above the player, "Back to all streams" link below content. Theme override path: drop single-pkwy_stream.php into the theme root.
* Fix: the_content auto-prepend skips the player render when the custom single template is active so the player isn't drawn twice.

= 0.3.2 =
* Add: single Stream pages now auto-render the player above the post content. The_content filter prepends a `<mux-player>` so the theme's existing single.php chrome (Salient's, in this case) wraps it without any template override.
* Add: custom Salient-styled archive template at /streams/. Responsive 3/2/1-column grid with poster image, duration badge, audio-glyph fallback for audio streams, and pagination. Themes can override by dropping `archive-pkwy_stream.php` into the theme root.
* Add: editor-only placeholder on single pages when a stream isn't ready yet, so editors don't see a blank page.

= 0.3.1 =
* Fix: the "1x" playback-rate button is finally hidden. The CSS-only approach in 0.2.6 wasn't matching this version of mux-player's part names. Now we set `playbackrates="1"` on every <mux-player> — Mux Player hides the rate selector internally when only one rate is configured. Expanded CSS fallback rules as well, covering more part-name variations and direct media-chrome element selectors.

= 0.3.0 =
* Architecture: row + page-header backgrounds now render plain `<video class="nectar-video-bg">` + HLS.js, matching the native pattern Salient itself uses (and the same approach proven on other MUX-backed sites). The `<mux-video>` Web Component was a Web Component whose host element didn't fully inherit Salient's `.nectar-video-bg` CSS — leading to size jumps and layout drift. Native `<video>` slots into Salient's existing video-bg DOM perfectly.
* Inline players (the [pkwy_mux] shortcode, the WPBakery PKWY MUX Stream element, the Salient-Lightbox display mode) keep using `<mux-player>` — that's where its UI is the whole point and Salient isn't styling those.
* Added: HLS.js (loaded from CDN, ~330KB gz) is enqueued on pages that have a row or page-header MUX background. Native HLS is preferred (Safari/iOS); HLS.js handles Chrome/Firefox/Edge.
* Removed: the @mux/mux-video CDN script registration (no longer used). Removed the mux-video.nectar-video-bg CSS rules (no longer needed — Salient's CSS applies natively to `<video>`).

= 0.2.12 =
* Fix: row video backgrounds no longer "jump" or render at the wrong size as the MUX video loads. <mux-video> is a Web Component whose host element has natural video dimensions by default and ignores Salient's `.nectar-video-bg` CSS rules (which were written for plain `<video>`). Added explicit positioning + object-fit:cover on `mux-video.nectar-video-bg` so the host fills its wrapper from the moment it renders.

= 0.2.11 =
* Fix: Row Settings now reliably shows "MUX Stream Background" on the Background tab. vc_row is lean-mapped in Salient's bundled WPBakery — its params load only on first access. Hook moved from vc_after_init priority 9999 to vc_before_init priority 999 (after Salient's own video-bg additions), so our WPBMap::getParam call triggers the lean-load and our subsequent vc_add_param writes directly to the live param list rather than the queue.
* Fix: Diagnostics tab now force-loads vc_row, full_width_section, and nectar_video_lightbox before probing for our param. Previously the diagnostic showed "NOT REGISTERED" for vc_row even when registration was fine in the editor, because the diagnostic page never triggered the lean-load.

= 0.2.10 =
* Fix: MUX Stream Background dropdown now actually appears on Salient row + full-width-section + video-lightbox settings. The shortcode_exists() guard was returning false in admin context (where shortcodes aren't registered), silently skipping the vc_add_param call. Replaced with the more reliable function_exists('vc_add_param') check.
* Fix: hook moved to vc_after_init priority 9999 so Salient's own vc_add_param calls (vc_before_init priority 10) finish first.
* Add: Diagnostics tab now shows whether pkwy_mux_stream is registered on each of the three Salient host elements, with the actual group/tab name for confirmation.

= 0.2.9 =
* Fix: "MUX Stream Background" dropdown on Salient row + full-width-section settings reliably lands on the Background tab. Now probes video_mp4 / video_webm / video_ogv / video_bg / video_external for an existing group, and falls back to literal "Background" if none have one.

= 0.2.8 =
* Fix: page-header background no longer breaks the page header layout. 0.2.7's meta-override approach made Salient render in video-bg mode without other layout values being right, producing a tiny narrow strip. Reverted that. Now the plugin injects a `<mux-video>` overlay into Salient's existing `#page-header-bg` (or similar) container — leaving whatever bg the user configured (image, no bg) intact for sizing, and laying the video on top with proper absolute positioning.

= 0.2.7 =
* (Reverted in 0.2.8) Auto-render via meta override caused page-header layout breakage on some configs.

= 0.2.6 =
* Fix: hide the "1x" playback-rate button (it didn't reliably honor the playbackrates attribute across mux-player versions). Removed via CSS ::part() across the names mux-player has used.
* Fix: "MUX Stream Background" dropdown on Salient rows + full-width sections now lands on the same tab as the row's existing MP4/WebM/OGV URL fields, by reading the group of Salient's video_mp4 param dynamically.

= 0.2.5 =
* Fix: the "1x" playback-rate button on the player chrome now works. mux-player needs a `playbackrates` attribute to make the button functional; we now ship "0.5 0.75 1 1.25 1.5 1.75 2" by default.

= 0.2.4 =
* Fix: Stream picker in the WPBakery PKWY MUX Stream element + the Salient row / full-width-section / video-lightbox extensions is now a native <select> dropdown sorted by stream title, instead of the autocomplete field that didn't reliably bind on all sites. Each option shows the stream's status and "[audio]" tag when relevant. Up to 500 streams; if the site grows past that we'll switch to a paginated picker.

= 0.2.3 =
* Fix: filename now actually populates after upload. The 0.2.2 attempt targeted events that mux-uploader doesn't dispatch and an <input> that lives inside the component's shadow DOM. The reliable signal is the `uploadstart` event's `e.detail.file`. Captured filename is sent to /attach and stored in postmeta; the meta box display is updated live.

= 0.2.2 =
* Fix: WAV (and other audio-only) uploads now reliably land as Audio. Webhook parser checks tracks[] for absence of a video track first, with a more lenient max_stored_resolution match as fallback.
* Add: GET /wp-json/pkwy-mux/v1/webhook now returns a friendly status JSON so you can confirm the route is alive in a browser without 404'ing.

= 0.2.1 =
* Fix: audio embeds (display="audio") no longer get an inline aspect-ratio: 16/9 when the underlying stream's media_type is video or unset. Aspect-ratio decision now tracks the rendered chrome rather than the source media type.
* Defensive CSS: .pkwy-mux--audio explicitly clears aspect-ratio so theme/page-builder rules can't reintroduce the bug.

= 0.2.0 =
* Render layer + [pkwy_mux] / [pkwy_mux_playlist] shortcodes.
* WPBakery element pkwy_mux_stream with five display modes.
* Salient-native extensions: vc_row, full_width_section, nectar_video_lightbox via vc_add_param().
* Page header + Nectar slider MUX background-video swap.
* Salient theme accent-color inheritance for mux-player.
* Diagnostics tab (API status, webhook log, encryption self-test).
* Stream list-table status filter, "Sync now" row action, bulk "Sync all pending" tool.

= 0.1.0 =
* Initial release.

== License ==

GPL-2.0-or-later. Author: Parkway Digital.
