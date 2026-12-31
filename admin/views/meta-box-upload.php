<?php
/**
 * Stream edit screen — MUX upload + status meta box.
 *
 * Locals: $post, $client_configured, $status, $playback, $asset, $duration,
 *         $aspect, $max_res, $media_type, $filename, $error, $quality,
 *         $created_at, $playback_url, $dashboard_url, $sync_url, $delete_url
 *
 * @package PKWY_MUX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! $client_configured ) :
	$settings_url = admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM . '&page=pkwy-mux-settings' );
	?>
	<div class="notice notice-warning inline">
		<p>
			<?php
			printf(
				/* translators: %s settings URL */
				wp_kses_post( __( 'MUX credentials are not configured yet. <a href="%s">Open settings</a>.', 'pkwy-mux' ) ),
				esc_url( $settings_url )
			);
			?>
		</p>
	</div>
	<?php
	return;
endif;

$has_asset    = ( '' !== (string) $asset );
$shortcode    = '[pkwy_mux id="' . (int) $post->ID . '"]';
$pretty_qual  = '';
if ( '' !== (string) $quality ) {
	$pretty_qual = ucfirst( (string) $quality );
}
$age_str = '';
if ( $created_at > 0 ) {
	$age      = max( 0, time() - $created_at );
	$age_days = (int) floor( $age / DAY_IN_SECONDS );
	if ( $age_days < 1 ) {
		$age_str = __( 'Created today', 'pkwy-mux' );
	} elseif ( 1 === $age_days ) {
		$age_str = __( 'Created 1 day ago', 'pkwy-mux' );
	} else {
		$age_str = sprintf(
			/* translators: %d days */
			__( 'Created %d days ago', 'pkwy-mux' ),
			$age_days
		);
	}
}
?>

<div class="pkwy-mux-meta">

	<?php if ( '' !== (string) $playback ) : ?>
		<div class="pkwy-mux-preview">
			<mux-player
				playback-id="<?php echo esc_attr( $playback ); ?>"
				stream-type="on-demand"
				<?php echo ( 'audio' === $media_type ) ? 'audio' : ''; ?>
				style="width: 100%; aspect-ratio: <?php echo esc_attr( '' !== (string) $aspect ? $aspect : ( 'audio' === $media_type ? 'auto' : '16/9' ) ); ?>;"
			></mux-player>
		</div>
	<?php endif; ?>

	<?php if ( $has_asset ) : ?>
		<div class="pkwy-mux-actions">
			<?php if ( '' !== $dashboard_url ) : ?>
				<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $dashboard_url ); ?>">
					<span class="dashicons dashicons-external"></span>
					<?php esc_html_e( 'Open in Mux dashboard', 'pkwy-mux' ); ?>
				</a>
			<?php endif; ?>

			<a class="button" href="<?php echo esc_url( $sync_url ); ?>">
				<span class="dashicons dashicons-update"></span>
				<?php esc_html_e( 'Sync now', 'pkwy-mux' ); ?>
			</a>

			<?php if ( '' !== $delete_url ) : ?>
				<a class="button pkwy-mux-button-danger"
				   href="<?php echo esc_url( $delete_url ); ?>"
				   data-pkwy-mux-confirm-delete>
					<span class="dashicons dashicons-trash"></span>
					<?php esc_html_e( 'Delete asset on Mux', 'pkwy-mux' ); ?>
				</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="pkwy-mux-status-row">
		<dl>
			<dt><?php esc_html_e( 'Status', 'pkwy-mux' ); ?></dt>
			<dd>
				<span class="pkwy-mux-pill pkwy-mux-pill--<?php echo esc_attr( sanitize_html_class( $status ? $status : 'none' ) ); ?>"
					data-pkwy-mux-status>
					<?php echo esc_html( $status ? $status : __( 'no upload yet', 'pkwy-mux' ) ); ?>
				</span>
			</dd>

			<dt><?php esc_html_e( 'Type', 'pkwy-mux' ); ?></dt>
			<dd data-pkwy-mux-type><?php echo esc_html( $media_type ? ucfirst( $media_type ) : '—' ); ?></dd>

			<dt><?php esc_html_e( 'Duration', 'pkwy-mux' ); ?></dt>
			<dd data-pkwy-mux-duration>
				<?php
				if ( $duration > 0 ) {
					$mins = floor( $duration / 60 );
					$secs = (int) ( $duration - ( $mins * 60 ) );
					echo esc_html( sprintf( '%d:%02d', $mins, $secs ) );
				} else {
					echo '—';
				}
				?>
			</dd>

			<dt><?php esc_html_e( 'Resolution', 'pkwy-mux' ); ?></dt>
			<dd data-pkwy-mux-resolution><?php echo esc_html( $max_res ? $max_res : '—' ); ?></dd>

			<?php if ( '' !== $pretty_qual || '' !== $age_str ) : ?>
				<dt><?php esc_html_e( 'Storage tier', 'pkwy-mux' ); ?></dt>
				<dd>
					<?php if ( '' !== $pretty_qual ) : ?>
						<span class="pkwy-mux-tier pkwy-mux-tier--<?php echo esc_attr( sanitize_html_class( strtolower( (string) $quality ) ) ); ?>"><?php echo esc_html( $pretty_qual ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $age_str ) : ?>
						<span class="pkwy-mux-muted"><?php echo esc_html( $age_str ); ?></span>
					<?php endif; ?>
				</dd>
			<?php endif; ?>

			<dt><?php esc_html_e( 'Filename', 'pkwy-mux' ); ?></dt>
			<dd data-pkwy-mux-filename><?php echo esc_html( $filename ? $filename : '—' ); ?></dd>

			<dt><?php esc_html_e( 'Playback ID', 'pkwy-mux' ); ?></dt>
			<dd>
				<code data-pkwy-mux-playback><?php echo esc_html( $playback ? $playback : '—' ); ?></code>
				<?php if ( '' !== (string) $playback ) : ?>
					<button type="button" class="button-link pkwy-mux-copy" data-pkwy-mux-copy="<?php echo esc_attr( $playback ); ?>" title="<?php esc_attr_e( 'Copy playback ID', 'pkwy-mux' ); ?>">
						<span class="dashicons dashicons-clipboard"></span>
						<?php esc_html_e( 'Copy', 'pkwy-mux' ); ?>
					</button>
				<?php endif; ?>
			</dd>

			<?php if ( '' !== (string) $playback_url ) : ?>
				<dt><?php esc_html_e( 'Playback URL', 'pkwy-mux' ); ?></dt>
				<dd>
					<code><?php echo esc_html( $playback_url ); ?></code>
					<button type="button" class="button-link pkwy-mux-copy" data-pkwy-mux-copy="<?php echo esc_attr( $playback_url ); ?>" title="<?php esc_attr_e( 'Copy HLS URL', 'pkwy-mux' ); ?>">
						<span class="dashicons dashicons-clipboard"></span>
						<?php esc_html_e( 'Copy', 'pkwy-mux' ); ?>
					</button>
				</dd>
			<?php endif; ?>

			<dt><?php esc_html_e( 'Asset ID', 'pkwy-mux' ); ?></dt>
			<dd>
				<code data-pkwy-mux-asset><?php echo esc_html( $asset ? $asset : '—' ); ?></code>
				<?php if ( '' !== (string) $asset ) : ?>
					<button type="button" class="button-link pkwy-mux-copy" data-pkwy-mux-copy="<?php echo esc_attr( $asset ); ?>" title="<?php esc_attr_e( 'Copy asset ID', 'pkwy-mux' ); ?>">
						<span class="dashicons dashicons-clipboard"></span>
						<?php esc_html_e( 'Copy', 'pkwy-mux' ); ?>
					</button>
				<?php endif; ?>
			</dd>

			<dt><?php esc_html_e( 'Shortcode', 'pkwy-mux' ); ?></dt>
			<dd>
				<code><?php echo esc_html( $shortcode ); ?></code>
				<button type="button" class="button-link pkwy-mux-copy" data-pkwy-mux-copy="<?php echo esc_attr( $shortcode ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'pkwy-mux' ); ?>">
					<span class="dashicons dashicons-clipboard"></span>
					<?php esc_html_e( 'Copy', 'pkwy-mux' ); ?>
				</button>
			</dd>
		</dl>
	</div>

	<?php
	if ( $has_asset && 'ready' === (string) $status && '' !== (string) $playback && 'audio' !== (string) $media_type ) :
		$thumb_time = \PKWY_MUX\Render::stream_thumb_time( $post->ID );
		$thumb_fit  = \PKWY_MUX\Render::stream_thumb_fit( $post->ID );
		$thumb_anim = \PKWY_MUX\Render::stream_thumb_animated( $post->ID );
		$preview    = \PKWY_MUX\Render::mux_thumbnail_url( $playback, array(
			'width'    => 600,
			'time'     => $thumb_time,
			'fit_mode' => $thumb_fit,
			'animated' => $thumb_anim,
		) );
		?>
		<div class="pkwy-mux-thumbnail" data-pkwy-mux-thumbnail-panel data-pkwy-mux-post-id="<?php echo (int) $post->ID; ?>">
			<h4><?php esc_html_e( 'Thumbnail', 'pkwy-mux' ); ?></h4>
			<p class="description">
				<?php esc_html_e( 'Pick the frame Mux uses as the poster (and the row / page-header background placeholder). Scrub the player above to a frame, then click "Use this frame".', 'pkwy-mux' ); ?>
			</p>

			<div class="pkwy-mux-thumbnail-controls">
				<button type="button" class="button" data-pkwy-mux-thumb-capture>
					<span class="dashicons dashicons-camera"></span>
					<?php esc_html_e( 'Use current frame', 'pkwy-mux' ); ?>
				</button>
				<label class="pkwy-mux-thumb-time">
					<?php esc_html_e( 'Time', 'pkwy-mux' ); ?>
					<input type="number"
						min="0"
						step="0.1"
						value="<?php echo esc_attr( (string) $thumb_time ); ?>"
						data-pkwy-mux-thumb-time
						style="width: 90px;" />
					<?php esc_html_e( 'sec', 'pkwy-mux' ); ?>
				</label>
				<label class="pkwy-mux-thumb-fit">
					<?php esc_html_e( 'Fit', 'pkwy-mux' ); ?>
					<select data-pkwy-mux-thumb-fit>
						<option value=""           <?php selected( $thumb_fit, '' ); ?>><?php esc_html_e( 'Default', 'pkwy-mux' ); ?></option>
						<option value="preserve"   <?php selected( $thumb_fit, 'preserve' ); ?>><?php esc_html_e( 'Preserve', 'pkwy-mux' ); ?></option>
						<option value="smartcrop"  <?php selected( $thumb_fit, 'smartcrop' ); ?>><?php esc_html_e( 'Smartcrop', 'pkwy-mux' ); ?></option>
						<option value="crop"       <?php selected( $thumb_fit, 'crop' ); ?>><?php esc_html_e( 'Crop', 'pkwy-mux' ); ?></option>
						<option value="pad"        <?php selected( $thumb_fit, 'pad' ); ?>><?php esc_html_e( 'Pad', 'pkwy-mux' ); ?></option>
						<option value="stretch"    <?php selected( $thumb_fit, 'stretch' ); ?>><?php esc_html_e( 'Stretch', 'pkwy-mux' ); ?></option>
					</select>
				</label>
				<label class="pkwy-mux-thumb-anim">
					<input type="checkbox" data-pkwy-mux-thumb-animated <?php checked( $thumb_anim ); ?> />
					<?php esc_html_e( 'Animated preview (5 s loop)', 'pkwy-mux' ); ?>
				</label>
				<button type="button" class="button button-link" data-pkwy-mux-thumb-reset>
					<?php esc_html_e( 'Reset to first frame', 'pkwy-mux' ); ?>
				</button>
			</div>

			<div class="pkwy-mux-thumbnail-preview">
				<img alt="" data-pkwy-mux-thumb-preview src="<?php echo esc_url( $preview ); ?>" />
			</div>
		</div>
	<?php endif; ?>

	<?php if ( $has_asset && 'ready' === (string) $status ) : ?>
		<div class="pkwy-mux-features">
			<div class="pkwy-mux-feature">
				<div class="pkwy-mux-feature-head">
					<strong><?php esc_html_e( 'Captions', 'pkwy-mux' ); ?></strong>
					<?php if ( $has_captions ) : ?>
						<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'Available', 'pkwy-mux' ); ?></span>
					<?php else : ?>
						<span class="pkwy-mux-pill pkwy-mux-pill--none"><?php esc_html_e( 'Not generated', 'pkwy-mux' ); ?></span>
					<?php endif; ?>
				</div>
				<p class="description">
					<?php
					$caption_language = \PKWY_MUX\Direct_Upload::language_name( \PKWY_MUX\Direct_Upload::caption_language( $post->ID ) );
					/* translators: %s language name */
					echo esc_html( sprintf( __( 'Mux generates %s subtitles automatically (about 30–60 seconds). The CC button on the player appears once they are ready.', 'pkwy-mux' ), $caption_language ) );
					?>
				</p>
				<?php if ( ! $has_captions ) : ?>
					<button type="button" class="button" data-pkwy-mux-generate-captions data-pkwy-mux-post-id="<?php echo (int) $post->ID; ?>">
						<span class="dashicons dashicons-format-status"></span>
						<?php
						/* translators: %s language name */
						echo esc_html( sprintf( __( 'Generate captions (%s)', 'pkwy-mux' ), $caption_language ) );
						?>
					</button>
				<?php endif; ?>
			</div>

			<div class="pkwy-mux-feature">
				<div class="pkwy-mux-feature-head">
					<strong><?php esc_html_e( 'Allow download', 'pkwy-mux' ); ?></strong>
					<?php if ( 'ready' === $static_status ) : ?>
						<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'Ready', 'pkwy-mux' ); ?></span>
					<?php elseif ( 'preparing' === $static_status ) : ?>
						<span class="pkwy-mux-pill pkwy-mux-pill--preparing"><?php esc_html_e( 'Preparing', 'pkwy-mux' ); ?></span>
					<?php elseif ( $download_on ) : ?>
						<span class="pkwy-mux-pill pkwy-mux-pill--preparing"><?php esc_html_e( 'Requested', 'pkwy-mux' ); ?></span>
					<?php else : ?>
						<span class="pkwy-mux-pill pkwy-mux-pill--none"><?php esc_html_e( 'Off', 'pkwy-mux' ); ?></span>
					<?php endif; ?>
				</div>
				<p class="description">
					<?php
					if ( 'audio' === (string) $media_type ) {
						esc_html_e( 'Generates an .m4a download link visitors can save for offline use. Mux\'s standard renditions are free.', 'pkwy-mux' );
					} else {
						esc_html_e( 'Generates downloadable MP4 files. Mux\'s standard renditions are free; capped-1080p / DVR tiers are paid.', 'pkwy-mux' );
					}
					?>
				</p>
				<label class="pkwy-mux-toggle">
					<input type="checkbox"
						<?php checked( $download_on, true ); ?>
						data-pkwy-mux-download-toggle
						data-pkwy-mux-post-id="<?php echo (int) $post->ID; ?>" />
					<?php esc_html_e( 'Make a downloadable copy available', 'pkwy-mux' ); ?>
				</label>
				<?php if ( '' !== $download_url ) : ?>
					<p class="pkwy-mux-download-link">
						<a href="<?php echo esc_url( $download_url ); ?>" target="_blank" rel="noopener">
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Test download link', 'pkwy-mux' ); ?>
						</a>
					</p>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( '' !== (string) $error ) : ?>
		<div class="notice notice-error inline" data-pkwy-mux-error>
			<p><?php echo esc_html( $error ); ?></p>
		</div>
	<?php endif; ?>

	<div class="pkwy-mux-uploader-wrap">
		<h4><?php echo $has_asset ? esc_html__( 'Replace upload', 'pkwy-mux' ) : esc_html__( 'Upload to MUX', 'pkwy-mux' ); ?></h4>
		<p class="description">
			<?php esc_html_e( 'Drag a file or click to browse. Files are sent directly from your browser to MUX — they don\'t pass through this site\'s server.', 'pkwy-mux' ); ?>
		</p>

		<?php
		$plugin_settings = \PKWY_MUX\Plugin::settings();
		$default_quality = isset( $plugin_settings['default_video_quality'] ) ? (string) $plugin_settings['default_video_quality'] : 'basic';
		// What the editor previously chose for *this* stream — '' means
		// "fall through to the plugin default".
		$current_quality = (string) $quality;
		if ( '' === $current_quality && ! $has_asset ) {
			// Use the override stored before upload (if any), otherwise blank
			// to fall through to the plugin default.
			$current_quality = (string) get_post_meta( $post->ID, PKWY_MUX_META_VIDEO_QUALITY, true );
		}
		wp_nonce_field( 'pkwy_mux_quality_' . (int) $post->ID, 'pkwy_mux_quality_nonce' );
		?>
		<p class="pkwy-mux-quality-pick">
			<label for="pkwy_mux_quality">
				<strong><?php esc_html_e( 'Quality tier for this upload', 'pkwy-mux' ); ?>:</strong>
			</label>
			<select id="pkwy_mux_quality" name="pkwy_mux_quality" <?php disabled( $has_asset ); ?>>
				<option value=""        <?php selected( $current_quality, '' ); ?>><?php
					/* translators: %s tier name */
					echo esc_html( sprintf( __( 'Use plugin default (%s)', 'pkwy-mux' ), ucfirst( $default_quality ) ) );
				?></option>
				<option value="basic"   <?php selected( $current_quality, 'basic' ); ?>><?php esc_html_e( 'Basic', 'pkwy-mux' ); ?></option>
				<option value="plus"    <?php selected( $current_quality, 'plus' ); ?>><?php esc_html_e( 'Plus', 'pkwy-mux' ); ?></option>
				<option value="premium" <?php selected( $current_quality, 'premium' ); ?>><?php esc_html_e( 'Premium', 'pkwy-mux' ); ?></option>
			</select>
			<?php if ( $has_asset ) : ?>
				<span class="pkwy-mux-muted"><?php esc_html_e( 'Locked — Mux can\'t change tier in place. Re-upload to change.', 'pkwy-mux' ); ?></span>
			<?php endif; ?>
		</p>

		<mux-uploader id="pkwy-mux-uploader"></mux-uploader>

		<p class="pkwy-mux-uploader-status" data-pkwy-mux-uploader-status></p>
	</div>

	<details class="pkwy-mux-shortcode">
		<summary><?php esc_html_e( 'How to embed this stream', 'pkwy-mux' ); ?></summary>
		<p><?php esc_html_e( 'Shortcode:', 'pkwy-mux' ); ?>
			<code><?php echo esc_html( $shortcode ); ?></code>
		</p>
		<p><?php esc_html_e( 'Or use the "PKWY MUX Stream" element in WPBakery (under Media).', 'pkwy-mux' ); ?></p>
	</details>

	<p class="pkwy-mux-feedback" data-pkwy-mux-feedback aria-live="polite"></p>

</div>
