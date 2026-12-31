<?php
/**
 * @package PKWY_MUX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings = \PKWY_MUX\Plugin::settings();
$webhook_url = rest_url( PKWY_MUX_REST_NS . '/webhook' );
$has_secret  = isset( $settings['mux_token_secret'] ) && '' !== $settings['mux_token_secret'];
$has_hook    = isset( $settings['webhook_secret'] ) && '' !== $settings['webhook_secret'];

$current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
$tabs = array(
	'general'     => __( 'General', 'pkwy-mux' ),
	'cost'        => __( 'Cost', 'pkwy-mux' ),
	'diagnostics' => __( 'Diagnostics', 'pkwy-mux' ),
);
$base_url = admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM . '&page=pkwy-mux-settings' );
?>
<div class="wrap pkwy-mux-settings">
	<h1><?php esc_html_e( 'PKWY MUX Settings', 'pkwy-mux' ); ?></h1>

	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'pkwy-mux' ); ?>">
		<?php foreach ( $tabs as $slug => $label ) :
			$cls = 'nav-tab' . ( $current_tab === $slug ? ' nav-tab-active' : '' );
			$url = $base_url . ( 'general' === $slug ? '' : '&tab=' . $slug );
			?>
			<a href="<?php echo esc_url( $url ); ?>" class="<?php echo esc_attr( $cls ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php if ( 'diagnostics' === $current_tab ) : ?>
		<?php include __DIR__ . '/settings-diagnostics.php'; ?>
		<?php return; ?>
	<?php endif; ?>

	<?php if ( 'cost' === $current_tab ) : ?>
		<?php include __DIR__ . '/settings-cost.php'; ?>
		<?php return; ?>
	<?php endif; ?>

	<form method="post" action="options.php">
		<?php settings_fields( 'pkwy_mux_settings_group' ); ?>

		<h2><?php esc_html_e( 'API Credentials', 'pkwy-mux' ); ?></h2>
		<p class="description">
			<?php
			printf(
				/* translators: %s mux dashboard link */
				wp_kses_post( __( 'Create an Access Token in the %s with full Video read/write permission.', 'pkwy-mux' ) ),
				'<a href="https://dashboard.mux.com/settings/access-tokens" target="_blank" rel="noopener">MUX dashboard</a>'
			);
			?>
		</p>

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><label for="pkwy_mux_token_id"><?php esc_html_e( 'Mux Token ID', 'pkwy-mux' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="pkwy_mux_token_id"
							name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[mux_token_id]"
							value="<?php echo esc_attr( isset( $settings['mux_token_id'] ) ? $settings['mux_token_id'] : '' ); ?>"
							autocomplete="off" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pkwy_mux_token_secret"><?php esc_html_e( 'Mux Token Secret', 'pkwy-mux' ); ?></label></th>
					<td>
						<input type="password" class="regular-text code" id="pkwy_mux_token_secret"
							name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[mux_token_secret]"
							value="" placeholder="<?php echo $has_secret ? esc_attr__( '••••••••  (saved — leave blank to keep)', 'pkwy-mux' ) : ''; ?>"
							autocomplete="new-password" />
						<p class="description"><?php esc_html_e( 'Stored encrypted at rest. Leave blank on subsequent saves to keep the existing value.', 'pkwy-mux' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pkwy_mux_env_key"><?php esc_html_e( 'Mux Data Env Key', 'pkwy-mux' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="pkwy_mux_env_key"
							name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[mux_env_key]"
							value="<?php echo esc_attr( isset( $settings['mux_env_key'] ) ? $settings['mux_env_key'] : '' ); ?>"
							autocomplete="off" />
						<p class="description"><?php esc_html_e( 'Optional. Enables analytics in Mux Data. Find it under Data → Environments.', 'pkwy-mux' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Webhooks', 'pkwy-mux' ); ?></h2>

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Webhook URL', 'pkwy-mux' ); ?></th>
					<td>
						<code class="pkwy-mux-copy-target"><?php echo esc_html( $webhook_url ); ?></code>
						<button type="button" class="button button-secondary pkwy-mux-copy" data-target=".pkwy-mux-copy-target">
							<?php esc_html_e( 'Copy', 'pkwy-mux' ); ?>
						</button>
						<p class="description"><?php esc_html_e( 'Add this URL as a webhook endpoint in MUX → Settings → Webhooks. Subscribe to at least video.upload.* and video.asset.* events.', 'pkwy-mux' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pkwy_mux_webhook_secret"><?php esc_html_e( 'Webhook Signing Secret', 'pkwy-mux' ); ?></label></th>
					<td>
						<input type="password" class="regular-text code" id="pkwy_mux_webhook_secret"
							name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[webhook_secret]"
							value="" placeholder="<?php echo $has_hook ? esc_attr__( '••••••••  (saved — leave blank to keep)', 'pkwy-mux' ) : ''; ?>"
							autocomplete="new-password" />
						<p class="description"><?php esc_html_e( 'Generated by MUX when you create the webhook endpoint. Required — webhooks without a verifiable signature are rejected.', 'pkwy-mux' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Behavior', 'pkwy-mux' ); ?></h2>

		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><label for="pkwy_mux_default_post_status"><?php esc_html_e( 'Post-upload status', 'pkwy-mux' ); ?></label></th>
					<td>
						<?php $current_status = isset( $settings['default_post_status'] ) ? $settings['default_post_status'] : 'draft'; ?>
						<select id="pkwy_mux_default_post_status" name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[default_post_status]">
							<option value="draft"   <?php selected( $current_status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'pkwy-mux' ); ?></option>
							<option value="publish" <?php selected( $current_status, 'publish' ); ?>><?php esc_html_e( 'Publish', 'pkwy-mux' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'After an upload finishes, the Stream post becomes this status.', 'pkwy-mux' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pkwy_mux_default_video_quality"><?php esc_html_e( 'Default video quality tier', 'pkwy-mux' ); ?></label></th>
					<td>
						<?php $current_q = isset( $settings['default_video_quality'] ) ? $settings['default_video_quality'] : 'basic'; ?>
						<select id="pkwy_mux_default_video_quality" name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[default_video_quality]">
							<option value="basic"   <?php selected( $current_q, 'basic' ); ?>><?php esc_html_e( 'Basic — best for most sites (default)', 'pkwy-mux' ); ?></option>
							<option value="plus"    <?php selected( $current_q, 'plus' ); ?>><?php esc_html_e( 'Plus — AI per-title encoding, sharper on complex content', 'pkwy-mux' ); ?></option>
							<option value="premium" <?php selected( $current_q, 'premium' ); ?>><?php esc_html_e( 'Premium — broadcast-grade ladder, highest cost', 'pkwy-mux' ); ?></option>
						</select>
						<p class="description">
							<?php
							printf(
								/* translators: %s anchor */
								wp_kses_post( __( 'Sent on every new direct upload. Determines per-minute storage and delivery pricing. See the %s tab for the full rate table.', 'pkwy-mux' ) ),
								'<a href="' . esc_url( $base_url . '&tab=cost' ) . '">' . esc_html__( 'Cost', 'pkwy-mux' ) . '</a>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pkwy_mux_default_bg_max_resolution"><?php esc_html_e( 'Background video max resolution', 'pkwy-mux' ); ?></label></th>
					<td>
						<?php
						$current_res = isset( $settings['default_bg_max_resolution'] ) ? $settings['default_bg_max_resolution'] : '1080p';
						?>
						<select id="pkwy_mux_default_bg_max_resolution" name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[default_bg_max_resolution]">
							<?php foreach ( \PKWY_MUX\Plugin::resolution_choices() as $val => $label ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $current_res, $val ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Caps the resolution streamed for row, full-width section, and page-header video backgrounds. Lower = less bandwidth, faster load. Defaults to 1080p — the sweet spot for most desktop layouts. Per-row override available in WPBakery row settings.', 'pkwy-mux' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Transcript heading', 'pkwy-mux' ); ?></th>
					<td>
						<?php // The hidden 0 is what an unticked box submits. ?>
						<input type="hidden" name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[show_transcript_title]" value="0" />
						<label for="pkwy_mux_show_transcript_title">
							<input type="checkbox" id="pkwy_mux_show_transcript_title"
								name="<?php echo esc_attr( PKWY_MUX_OPT_KEY ); ?>[show_transcript_title]"
								value="1" <?php checked( '0' !== (string) $settings['show_transcript_title'] ); ?> />
							<?php esc_html_e( 'Show the heading "Transcript: (stream title)" above an opened transcript', 'pkwy-mux' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Screen readers announce the title either way.', 'pkwy-mux' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>

		<p>
			<?php submit_button( __( 'Save settings', 'pkwy-mux' ), 'primary', 'submit', false ); ?>
			<button type="button" class="button button-secondary pkwy-mux-test-conn">
				<?php esc_html_e( 'Test connection', 'pkwy-mux' ); ?>
			</button>
			<span class="pkwy-mux-test-result" aria-live="polite"></span>
		</p>
	</form>
</div>
