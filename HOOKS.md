# Extending PKWY MUX

Change how the plugin behaves from your theme's `functions.php` or from your own plugin. Never edit the plugin's files: the next update replaces them.

There are three ways, in the order to try them:

1. **Filters and actions** change part of what the plugin does. Best choice: you keep getting fixes.
2. **Replaceable functions** swap out a whole piece of output. You then maintain that piece.
3. **Template files** copied into your theme replace a whole page.

All of this needs version 0.14.0 or newer.

```php
// functions.php: brand color on every player.
add_filter( 'pkwy_mux_render_args', function ( $args, $stream_id ) {
	$args['accent_color'] = '#c8102e';
	return $args;
}, 10, 2 );
```

Always return the value from a filter. If a callback returns the wrong type, or nothing, the plugin ignores it and carries on.

## Filters

### Player

| Filter | Arguments | Use it to |
|---|---|---|
| `pkwy_mux_render_args` | `$args, $stream_id` | change display, autoplay, colors, class, resolution limits and so on. Every key is listed in `Render::default_args()`. |
| `pkwy_mux_player_attributes` | `$attributes, $stream_id, $args` | add or remove `<mux-player>` attributes. `true` prints a bare attribute; `false` or `null` leaves it out. Values are escaped for you. |
| `pkwy_mux_player_classes` | `$classes, $stream_id, $args` | change the wrapper's CSS classes. |
| `pkwy_mux_stream_html` | `$html, $stream_id, $args` | wrap or change the finished player. `$args['display']` says which kind it is. |
| `pkwy_mux_lightbox_html` | `$html, $stream_id, $args` | change the play button and its popup, including Salient's own lightbox element. |
| `pkwy_mux_download_link` | `$html, $stream_id, $url, $media_type` | change or remove the download link. Return `''` to remove it. |
| `pkwy_mux_portfolio_popup_html` | `$html, $stream_id, $post, $project_style` | change the play link on a Salient portfolio item. |

### Images

| Filter | Arguments | Use it to |
|---|---|---|
| `pkwy_mux_poster_url` | `$url, $stream_id, $args` | choose the still image. `$args['context']` is `player`, `lightbox_preview`, `background` or `archive`. |
| `pkwy_mux_thumbnail_args` | `$args, $playback_id` | change the size, time or crop of frames taken from Mux. |

### Background videos

| Filter | Arguments | Use it to |
|---|---|---|
| `pkwy_mux_background_stream_id` | `$stream_id, $where, $what` | choose the stream, even where none was picked. Return `0` for none. See below. |
| `pkwy_mux_background_attributes` | `$attributes, $context` | change the `<video>` attributes on rows and sections. Keep the `nectar-video-bg` class and the `data-pkwy-mux-*` attributes, or the video will not start. |
| `pkwy_mux_background_targets` | `$targets` | change the page header and slider list handed to JavaScript, such as the `selectors` it looks for. |
| `pkwy_mux_random_pool` | `$stream_ids, $tag, $attr` | change which streams a random row picks from. |

For `pkwy_mux_background_stream_id`, `$where` is `page_header` (`$what` is the page ID), `nectar_slider` (`$what` is the slide ID), or `vc_row`, `vc_section` or `full_width_section` (`$what` is the element's attributes). Audio streams and streams that are not ready are ignored.

### Playlists and transcripts

| Filter | Arguments | Use it to |
|---|---|---|
| `pkwy_mux_playlist_items` | `$items, $playlist_id` | reorder, rename, add or remove. Each item has `stream_id`, `title` and `args`; only `stream_id` is required. |
| `pkwy_mux_playlist_item_html` | `$html, $item, $playlist_id` | change one entry. |
| `pkwy_mux_playlist_html` | `$html, $playlist_id, $items, $atts` | change the whole `[pkwy_mux_playlist]` output. |
| `pkwy_mux_transcript_args` | `$args, $stream_id` | set `heading`, `heading_tag` (`h2` to `h6`), `show_title`, `link_text`, `close_text`, `style` or `class`. |
| `pkwy_mux_transcript_html` | `$html, $stream_id, $args` | change the finished transcript. |

### Templates, post types, uploads

| Filter | Arguments | Use it to |
|---|---|---|
| `pkwy_mux_template_path` | `$path, $post_type, $kind` | use another template file. `$kind` is `single` or `archive`. Return `''` for the theme's normal template. |
| `pkwy_mux_stream_post_type_args` | `$args` | change labels, the `/streams` address and so on. After an address change, visit Settings, Permalinks and save. |
| `pkwy_mux_playlist_post_type_args` | `$args` | the same for playlists. |
| `pkwy_mux_upload_settings` | `$settings, $stream_id` | set `video_quality` (`basic`, `plus`, `premium`) and `post_status` (`draft`, `publish`) for new uploads. |
| `pkwy_mux_caption_language` | `$code, $stream_id` | generate captions in another language, for example `es`. Mux decides which languages it supports. |
| `pkwy_mux_sync_query_args` | `$args` | change which waiting streams the 5-minute check looks at. |

## Actions

| Action | Arguments | Runs |
|---|---|---|
| `pkwy_mux_stream_ready` | `$stream_id, $asset` | once, when a stream becomes playable |
| `pkwy_mux_stream_errored` | `$stream_id, $message, $data` | once, when an upload or encode fails |
| `pkwy_mux_stream_deleted` | `$stream_id, $asset_id, $source` | when the video is deleted from Mux, so not when a stream is deleted but another still uses its video. `$source` is `post` (the stream was deleted), `admin` (the delete button) or `mux` |
| `pkwy_mux_before_title`, `pkwy_mux_after_title` | `$post_id, $post_type` | on single stream and playlist pages |
| `pkwy_mux_before_player`, `pkwy_mux_after_player` | `$post_id, $post_type` | the same |
| `pkwy_mux_before_body`, `pkwy_mux_after_body` | `$post_id, $post_type` | the same |
| `pkwy_mux_before_archive_card`, `pkwy_mux_after_archive_card` | `$post_id, $post_type` | inside each card on the archive pages |

```php
// Email someone when a video is ready.
add_action( 'pkwy_mux_stream_ready', function ( $stream_id ) {
	wp_mail( 'editor@example.com', 'Video ready', get_the_title( $stream_id ) );
} );
```

The three stream actions can run during a webhook or a scheduled check, with nobody logged in. Keep them quick.

## Replaceable functions

Declare any of these in `functions.php` or a plugin and yours is used instead. The matching filters still run on what you return.

| Function | Built-in version |
|---|---|
| `pkwy_mux_render_player( $stream_id, $playback_id, $media_type, $args )` | `\PKWY_MUX\Render::default_player()` |
| `pkwy_mux_render_lightbox( $stream_id, $playback_id, $media_type, $args )` | `\PKWY_MUX\Render::default_lightbox()` |
| `pkwy_mux_render_inline_player( $stream_id, $playback_id, $media_type, $args )` | `\PKWY_MUX\Render::default_inline_player()` |
| `pkwy_mux_render_playlist( $playlist_id, $items, $atts )` | `\PKWY_MUX\Shortcode::default_playlist()` |
| `pkwy_mux_render_transcript( $stream_id, $transcript, $args )` | `\PKWY_MUX\Transcript::default_html()` |
| `pkwy_mux_background_video_html( $attributes, $context )` | `\PKWY_MUX\VC_Salient_Extensions::default_background_video()` |
| `pkwy_mux_get_poster_url( $stream_id, $playback_id, $args )` | `\PKWY_MUX\Render::default_poster_url()` |

```php
function pkwy_mux_render_player( $stream_id, $playback_id, $media_type, $args ) {
	$player = \PKWY_MUX\Render::default_player( $stream_id, $playback_id, $media_type, $args );
	return '<figure>' . $player . '<figcaption>' . esc_html( get_the_title( $stream_id ) ) . '</figcaption></figure>';
}
```

- To reuse the original, call the built-in version in the right-hand column. The plugin does not declare the functions in the left-hand column itself, so there is nothing else by that name to call.
- Escape what you print. The built-in versions do; yours has to do it itself.
- The plugin checks `function_exists()` each time it renders, so it does not matter whether your file loads before or after it.
- Two places declaring the same function is a PHP error. If a theme and a plugin might both do it, wrap yours in `if ( ! function_exists( '...' ) )`.
- `pkwy_mux_render_playlist()` covers the shortcode. The playlist page is a template; use the item filters there.
- `pkwy_mux_background_video_html()` covers rows and sections. Page header and slider videos are built in the browser; use `pkwy_mux_background_targets`.

## Templates

Copy any of these from the plugin's `templates` folder into the top level of your theme, keeping the name:
`single-pkwy_stream.php`, `archive-pkwy_stream.php`, `single-pkwy_stream_playlist.php`, `archive-pkwy_stream_playlist.php`.

## JavaScript events

They bubble, so listen on `document`.

| Event | `event.detail` | Fires |
|---|---|---|
| `pkwy-mux:ready` | `{}` | once, when the plugin's script has set up the page |
| `pkwy-mux:background-attached` | `{ playbackId, hls }` | on each background `<video>`. `hls` is the HLS.js object, or `null` where the browser plays it natively |
| `pkwy-mux:carousel-change` | `{ index, count }` | on the carousel when the first visible slide changes |

After adding streams to a page yourself, ask for another pass:

```js
document.dispatchEvent( new CustomEvent( 'pkwy-mux:rescan' ) );
```

## What cannot be changed

Update signatures, webhook verification, stored Mux credentials and permission checks have no hooks, on purpose.
