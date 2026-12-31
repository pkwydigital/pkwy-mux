<?php
/**
 * Diagnostics tab — surfaces health info: API reachability, webhook config,
 * recent webhook events, queue depth.
 *
 * @package PKWY_MUX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings    = \PKWY_MUX\Plugin::settings();
$client      = new \PKWY_MUX\Mux_Client();
$webhook_url = rest_url( PKWY_MUX_REST_NS . '/webhook' );

$has_token  = $client->is_configured();
$has_secret = isset( $settings['webhook_secret'] ) && '' !== $settings['webhook_secret'];
$env_key    = isset( $settings['mux_env_key'] ) ? $settings['mux_env_key'] : '';

$next_cron = wp_next_scheduled( PKWY_MUX_CRON_SYNC );

// Pending streams (everything not 'ready' or empty).
$pending = new \WP_Query( array(
	'post_type'      => PKWY_MUX_CPT_STREAM,
	'post_status'    => 'any',
	'posts_per_page' => 1,
	'fields'         => 'ids',
	'meta_query'     => array(
		array(
			'key'     => PKWY_MUX_META_STATUS,
			'value'   => array( 'waiting', 'asset_created', 'preparing' ),
			'compare' => 'IN',
		),
	),
) );
$pending_count = (int) $pending->found_posts;

$errored = new \WP_Query( array(
	'post_type'      => PKWY_MUX_CPT_STREAM,
	'post_status'    => 'any',
	'posts_per_page' => 1,
	'fields'         => 'ids',
	'meta_query'     => array(
		array(
			'key'     => PKWY_MUX_META_STATUS,
			'value'   => 'errored',
			'compare' => '=',
		),
	),
) );
$errored_count = (int) $errored->found_posts;

$log = \PKWY_MUX\Webhook_Handler::get_log();

// Salient detection.
$salient_active   = ( wp_get_theme()->get( 'Name' ) === 'Salient' || wp_get_theme()->get( 'Template' ) === 'salient' );
$salient_colors   = \PKWY_MUX\Salient_Theme::colors();
$wpbakery_active  = function_exists( 'vc_map' );

$pending_streams_url = admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM . '&pkwy_mux_status=preparing' );
$errored_streams_url = admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM . '&pkwy_mux_status=errored' );
$sync_all_url        = wp_nonce_url(
	admin_url( 'admin-post.php?action=pkwy_mux_sync_all_pending' ),
	'pkwy_mux_sync_all_pending'
);
$clear_log_url       = wp_nonce_url(
	admin_url( 'admin-post.php?action=pkwy_mux_clear_webhook_log' ),
	'pkwy_mux_clear_webhook_log'
);
?>

<h2><?php esc_html_e( 'Diagnostics', 'pkwy-mux' ); ?></h2>
<p class="description"><?php esc_html_e( 'Quick health check across credentials, webhooks, and recent events.', 'pkwy-mux' ); ?></p>

<table class="widefat striped pkwy-mux-diag">
	<tbody>
		<tr>
			<th><?php esc_html_e( 'Mux API credentials', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( $has_token ) : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'configured', 'pkwy-mux' ); ?></span>
					<button type="button" class="button pkwy-mux-test-conn"><?php esc_html_e( 'Test connection', 'pkwy-mux' ); ?></button>
					<span class="pkwy-mux-test-result" aria-live="polite"></span>
					<?php
					$token_id_len = strlen( isset( $settings['mux_token_id'] ) ? $settings['mux_token_id'] : '' );
					$secret_len   = \PKWY_MUX\Mux_Client::stored_secret_length();
					$enc_ok       = \PKWY_MUX\Mux_Client::self_test_encryption();
					?>
					<div class="pkwy-mux-cred-detail">
						<small>
							<?php
							printf(
								/* translators: 1: token id length 2: secret length */
								esc_html__( 'Token ID: %1$d chars · Secret: %2$d chars (decrypted)', 'pkwy-mux' ),
								(int) $token_id_len,
								(int) $secret_len
							);
							?>
							·
							<?php if ( $enc_ok ) : ?>
								<span style="color:#00622a;"><?php esc_html_e( 'encryption round-trip OK', 'pkwy-mux' ); ?></span>
							<?php else : ?>
								<span style="color:#8a1f2c;"><?php esc_html_e( 'encryption round-trip FAILED — secret may be corrupted on save. Re-enter on the General tab.', 'pkwy-mux' ); ?></span>
							<?php endif; ?>
						</small>
					</div>
				<?php else : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--errored"><?php esc_html_e( 'missing', 'pkwy-mux' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Mux PHP SDK', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( defined( 'PKWY_MUX_SDK_AVAILABLE' ) && PKWY_MUX_SDK_AVAILABLE ) : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'loaded', 'pkwy-mux' ); ?></span>
					<small>
						<?php
						$sdk_version = defined( '\\MuxPhp\\Configuration::VERSION' ) ? \MuxPhp\Configuration::VERSION : '';
						if ( '' === $sdk_version && class_exists( '\\MuxPhp\\Configuration' ) ) {
							$cfg = \MuxPhp\Configuration::getDefaultConfiguration();
							if ( method_exists( $cfg, 'getUserAgent' ) ) {
								$sdk_version = $cfg->getUserAgent();
							}
						}
						printf(
							/* translators: %s SDK version */
							esc_html__( 'mux/mux-php %s — API calls delegate to the official SDK.', 'pkwy-mux' ),
							esc_html( $sdk_version ? $sdk_version : 'detected' )
						);
						?>
					</small>
				<?php else : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--none"><?php esc_html_e( 'not installed', 'pkwy-mux' ); ?></span>
					<small>
						<?php
						printf(
							/* translators: %s plugin path */
							esc_html__( 'Optional. Run %s from the plugin folder to install. The hand-rolled HTTP fallback is in use until then — same behavior either way.', 'pkwy-mux' ),
							'<code>composer install</code>'
						);
						?>
					</small>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Mux Data env key', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( '' !== $env_key ) : ?>
					<code><?php echo esc_html( $env_key ); ?></code>
				<?php else : ?>
					<em><?php esc_html_e( 'not set — analytics disabled', 'pkwy-mux' ); ?></em>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Webhook URL', 'pkwy-mux' ); ?></th>
			<td><code class="pkwy-mux-copy-target"><?php echo esc_html( $webhook_url ); ?></code></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Webhook signing secret', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( $has_secret ) : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'configured', 'pkwy-mux' ); ?></span>
				<?php else : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--errored"><?php esc_html_e( 'missing — webhooks will be rejected', 'pkwy-mux' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Salient theme', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( $salient_active ) : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'active', 'pkwy-mux' ); ?></span>
					<?php if ( ! empty( $salient_colors ) ) : ?>
						&nbsp;
						<?php foreach ( $salient_colors as $name => $val ) : ?>
							<span class="pkwy-mux-color-chip" title="<?php echo esc_attr( $name ); ?>" style="background:<?php echo esc_attr( $val ); ?>"></span>
						<?php endforeach; ?>
						<small style="margin-left:6px;"><?php esc_html_e( 'inherited by mux-player', 'pkwy-mux' ); ?></small>
					<?php endif; ?>
				<?php else : ?>
					<em><?php esc_html_e( 'not detected — Salient extensions are no-ops', 'pkwy-mux' ); ?></em>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'WPBakery (Visual Composer)', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( $wpbakery_active ) : ?>
					<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'active', 'pkwy-mux' ); ?></span>
				<?php else : ?>
					<em><?php esc_html_e( 'not detected — VC element not registered', 'pkwy-mux' ); ?></em>
				<?php endif; ?>
			</td>
		</tr>
		<?php if ( $wpbakery_active && class_exists( 'WPBMap' ) ) :
			// vc_row is lean-mapped: its params are loaded only when something
			// reads from it. Without forcing a load here, the probe below
			// would always report "NOT REGISTERED" on this admin page even
			// when registration is fine in the actual editor. setElementSettings
			// triggers the load and replays any queued vc_add_param activities.
			foreach ( array( 'vc_row', 'full_width_section', 'nectar_video_lightbox' ) as $tag ) {
				if ( method_exists( '\WPBMap', 'setElementSettings' ) ) {
					\WPBMap::setElementSettings( $tag );
				}
			}

			// Confirm our pkwy_mux_stream param is on each Salient host element.
			$probe_targets = array(
				'vc_row'                => __( 'Row', 'pkwy-mux' ),
				'full_width_section'    => __( 'Full-width Section', 'pkwy-mux' ),
				'nectar_video_lightbox' => __( 'Video Lightbox', 'pkwy-mux' ),
			);
			?>
			<tr>
				<th><?php esc_html_e( 'MUX Stream params on Salient elements', 'pkwy-mux' ); ?></th>
				<td>
					<?php foreach ( $probe_targets as $tag => $label ) :
						$p = \WPBMap::getParam( $tag, 'pkwy_mux_stream' );
						?>
						<div style="margin-bottom:4px;">
							<strong><?php echo esc_html( $label ); ?></strong>:
							<?php if ( is_array( $p ) ) : ?>
								<span class="pkwy-mux-pill pkwy-mux-pill--ready"><?php esc_html_e( 'registered', 'pkwy-mux' ); ?></span>
								<small>group: <code><?php echo esc_html( isset( $p['group'] ) ? $p['group'] : '(none)' ); ?></code></small>
							<?php else : ?>
								<span class="pkwy-mux-pill pkwy-mux-pill--errored"><?php esc_html_e( 'NOT registered', 'pkwy-mux' ); ?></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</td>
			</tr>
		<?php endif; ?>
		<tr>
			<th><?php esc_html_e( 'Pending streams', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( $pending_count > 0 ) : ?>
					<a href="<?php echo esc_url( $pending_streams_url ); ?>"><?php echo (int) $pending_count; ?></a>
					&middot;
					<a href="<?php echo esc_url( $sync_all_url ); ?>" class="button button-small"><?php esc_html_e( 'Sync all pending', 'pkwy-mux' ); ?></a>
				<?php else : ?>
					<span>0</span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Errored streams', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( $errored_count > 0 ) : ?>
					<a href="<?php echo esc_url( $errored_streams_url ); ?>"><?php echo (int) $errored_count; ?></a>
				<?php else : ?>
					<span>0</span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Background sync cron', 'pkwy-mux' ); ?></th>
			<td>
				<?php if ( $next_cron ) : ?>
					<?php
					$delta = $next_cron - time();
					$human = $delta > 0
						? sprintf( /* translators: %s human-readable interval */ __( 'in %s', 'pkwy-mux' ), human_time_diff( time(), $next_cron ) )
						: __( 'overdue', 'pkwy-mux' );
					?>
					<?php echo esc_html( $human ); ?>
				<?php else : ?>
					<em><?php esc_html_e( 'not scheduled', 'pkwy-mux' ); ?></em>
				<?php endif; ?>
			</td>
		</tr>
	</tbody>
</table>

<h3><?php esc_html_e( 'Recent webhook events', 'pkwy-mux' ); ?>
	<?php if ( ! empty( $log ) ) : ?>
		<a href="<?php echo esc_url( $clear_log_url ); ?>" class="button button-small" style="margin-left:8px;"><?php esc_html_e( 'Clear log', 'pkwy-mux' ); ?></a>
	<?php endif; ?>
</h3>

<?php if ( empty( $log ) ) : ?>
	<p><em><?php esc_html_e( 'No webhook events received yet.', 'pkwy-mux' ); ?></em></p>
	<p class="description">
		<?php
		printf(
			/* translators: %s mux dashboard link */
			esc_html__( 'Add a webhook in your %s, point it at the URL above, and pick at least video.upload.* + video.asset.* events.', 'pkwy-mux' ),
			'<a href="https://dashboard.mux.com/settings/webhooks" target="_blank" rel="noopener">MUX dashboard</a>'
		);
		?>
	</p>
<?php else : ?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th style="width:170px;"><?php esc_html_e( 'Time', 'pkwy-mux' ); ?></th>
				<th><?php esc_html_e( 'Event', 'pkwy-mux' ); ?></th>
				<th style="width:120px;"><?php esc_html_e( 'Stream', 'pkwy-mux' ); ?></th>
				<th style="width:110px;"><?php esc_html_e( 'Note', 'pkwy-mux' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $log as $entry ) :
				$ts        = isset( $entry['ts'] ) ? (int) $entry['ts'] : 0;
				$type      = isset( $entry['type'] ) ? (string) $entry['type'] : '';
				$post_id   = isset( $entry['post_id'] ) ? (int) $entry['post_id'] : 0;
				$note      = isset( $entry['note'] ) ? (string) $entry['note'] : '';
				$post_link = $post_id > 0 ? get_edit_post_link( $post_id ) : '';
			?>
				<tr>
					<td><small><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $ts ) ); ?></small></td>
					<td><code><?php echo esc_html( $type ); ?></code></td>
					<td>
						<?php if ( $post_link ) : ?>
							<a href="<?php echo esc_url( $post_link ); ?>">#<?php echo (int) $post_id; ?></a>
						<?php elseif ( $post_id > 0 ) : ?>
							#<?php echo (int) $post_id; ?>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
					<td><span class="pkwy-mux-pill pkwy-mux-pill--<?php echo esc_attr( sanitize_html_class( $note ) ); ?>"><?php echo esc_html( $note ); ?></span></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
</div>
