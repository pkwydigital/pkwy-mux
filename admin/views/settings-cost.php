<?php
/**
 * Cost tab — local estimate based on stored stream metadata + Mux published rates.
 *
 * @package PKWY_MUX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$quality = isset( $_GET['quality'] ) ? sanitize_key( $_GET['quality'] ) : 'basic';
if ( ! in_array( $quality, array( 'basic', 'plus', 'premium' ), true ) ) {
	$quality = 'basic';
}

$est = \PKWY_MUX\Cost_Estimator::estimate( $quality );

$base_url = admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM . '&page=pkwy-mux-settings&tab=cost' );

$fmt_money = function ( $v ) {
	if ( $v < 0.01 && $v > 0 ) {
		return '< $0.01';
	}
	return '$' . number_format( $v, 2 );
};

$fmt_minutes = function ( $m ) {
	if ( $m < 1 ) {
		return number_format( $m, 2 );
	}
	if ( $m < 60 ) {
		return number_format( $m, 1 );
	}
	return number_format( $m, 0 );
};
?>

<h2><?php esc_html_e( 'Cost', 'pkwy-mux' ); ?></h2>
<p class="description">
	<?php esc_html_e( 'Local estimate based on the streams stored in this site, applied against Mux\'s published price list.', 'pkwy-mux' ); ?>
	<a href="https://www.mux.com/docs/pricing/video" target="_blank" rel="noopener"><?php esc_html_e( 'View Mux pricing &rarr;', 'pkwy-mux' ); ?></a>
</p>

<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><?php esc_html_e( 'Video quality tier', 'pkwy-mux' ); ?></th>
		<td>
			<?php foreach ( array( 'basic' => 'Basic (free encoding)', 'plus' => 'Plus', 'premium' => 'Premium' ) as $key => $label ) :
				$cls = 'button' . ( $quality === $key ? ' button-primary' : '' );
				?>
				<a class="<?php echo esc_attr( $cls ); ?>" href="<?php echo esc_url( $base_url . '&quality=' . $key ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
			<p class="description" style="margin-top:8px;">
				<?php esc_html_e( "Mux's default for new accounts is Basic — encoding is free, storage and delivery are billed. Plus and Premium use AI-driven per-title encoding and cost more.", 'pkwy-mux' ); ?>
			</p>
		</td>
	</tr>
</table>

<h3><?php esc_html_e( 'Your library', 'pkwy-mux' ); ?></h3>

<table class="widefat striped" style="max-width:780px;">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Resolution', 'pkwy-mux' ); ?></th>
			<th style="text-align:right;"><?php esc_html_e( 'Streams', 'pkwy-mux' ); ?></th>
			<th style="text-align:right;"><?php esc_html_e( 'Total minutes', 'pkwy-mux' ); ?></th>
			<th style="text-align:right;"><?php esc_html_e( 'Storage rate', 'pkwy-mux' ); ?></th>
			<th style="text-align:right;"><?php esc_html_e( 'Monthly storage', 'pkwy-mux' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php
		$row_labels = array(
			'audio-only' => __( 'Audio only', 'pkwy-mux' ),
			'720p'       => 'Up to 720p',
			'1080p'      => '1080p',
			'1440p'      => '1440p (2K)',
			'2160p'      => '2160p (4K)',
			'unknown'    => __( 'Unknown / not yet ready', 'pkwy-mux' ),
		);
		foreach ( $row_labels as $key => $label ) :
			$b = $est['buckets'][ $key ];
			if ( 0 === $b['count'] && 0.0 === $b['minutes'] ) { continue; }
			$rate    = isset( $est['storage_rates'][ $key ] ) ? $est['storage_rates'][ $key ] : 0;
			$monthly = $b['minutes'] * $rate;
			?>
			<tr>
				<td><?php echo esc_html( $label ); ?></td>
				<td style="text-align:right;"><?php echo (int) $b['count']; ?></td>
				<td style="text-align:right;"><?php echo esc_html( $fmt_minutes( $b['minutes'] ) ); ?></td>
				<td style="text-align:right;">
					<?php if ( 'unknown' === $key ) : ?>
						<em>—</em>
					<?php else : ?>
						$<?php echo esc_html( number_format( $rate, 6 ) ); ?>/min/mo
					<?php endif; ?>
				</td>
				<td style="text-align:right;">
					<?php if ( 'unknown' === $key ) : ?>
						<em>—</em>
					<?php else : ?>
						<?php echo esc_html( $fmt_money( $monthly ) ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
	<tfoot>
		<tr>
			<th><?php esc_html_e( 'Total', 'pkwy-mux' ); ?></th>
			<th style="text-align:right;"><?php echo (int) $est['total_count']; ?></th>
			<th style="text-align:right;"><?php echo esc_html( $fmt_minutes( $est['total_minutes'] ) ); ?></th>
			<th></th>
			<th style="text-align:right;"><strong><?php echo esc_html( $fmt_money( $est['monthly_storage'] ) ); ?>/mo</strong></th>
		</tr>
	</tfoot>
</table>

<p style="margin-top:8px;">
	<strong><?php esc_html_e( 'Estimated annual storage:', 'pkwy-mux' ); ?></strong>
	<?php echo esc_html( $fmt_money( $est['annual_storage'] ) ); ?>
</p>

<h3><?php esc_html_e( 'Cold storage discounts (automatic)', 'pkwy-mux' ); ?></h3>
<p class="description">
	<?php esc_html_e( 'Mux automatically reduces storage cost on assets that aren\'t being viewed. You\'ll get this discount without any action — these reductions are applied to your bill, not to the estimate above.', 'pkwy-mux' ); ?>
</p>
<ul style="margin-left:20px;">
	<li><strong><?php esc_html_e( 'Infrequent (30+ days since last play):', 'pkwy-mux' ); ?></strong> <?php esc_html_e( '40% off the listed storage rate.', 'pkwy-mux' ); ?></li>
	<li><strong><?php esc_html_e( 'Cold (90+ days since last play):', 'pkwy-mux' ); ?></strong> <?php esc_html_e( '60% off the listed storage rate.', 'pkwy-mux' ); ?></li>
</ul>

<h3><?php esc_html_e( 'Delivery (streaming to viewers)', 'pkwy-mux' ); ?></h3>
<p class="description">
	<?php
	printf(
		/* translators: %s formatted minute count */
		esc_html__( "Mux gives you the first %s minutes of delivery free every month, across all video and audio. We can't measure your actual delivery without enabling Mux Data — check the Mux dashboard for real numbers.", 'pkwy-mux' ),
		'<strong>' . esc_html( number_format( \PKWY_MUX\Cost_Estimator::FREE_DELIVERY_MINUTES_PER_MONTH ) ) . '</strong>'
	);
	?>
</p>

<table class="widefat striped" style="max-width:780px;">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Resolution', 'pkwy-mux' ); ?></th>
			<th style="text-align:right;"><?php esc_html_e( 'Per minute delivered (after free tier)', 'pkwy-mux' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( array( 'audio-only' => 'Audio only', '720p' => 'Up to 720p', '1080p' => '1080p', '1440p' => '1440p (2K)', '2160p' => '2160p (4K)' ) as $key => $label ) : ?>
			<tr>
				<td><?php echo esc_html( $label ); ?></td>
				<td style="text-align:right;">$<?php echo esc_html( number_format( $est['delivery_rates'][ $key ], 6 ) ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<h3><?php esc_html_e( 'Input (encoding)', 'pkwy-mux' ); ?></h3>
<p class="description">
	<?php esc_html_e( 'One-time charge per minute when you upload a new video.', 'pkwy-mux' ); ?>
</p>
<table class="widefat striped" style="max-width:780px;">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Resolution', 'pkwy-mux' ); ?></th>
			<th style="text-align:right;"><?php esc_html_e( 'Per minute encoded', 'pkwy-mux' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( array( 'audio-only' => 'Audio only', '720p' => 'Up to 720p', '1080p' => '1080p', '1440p' => '1440p (2K)', '2160p' => '2160p (4K)' ) as $key => $label ) :
			$rate = $est['input_rates'][ $key ];
			?>
			<tr>
				<td><?php echo esc_html( $label ); ?></td>
				<td style="text-align:right;">
					<?php if ( 0 == $rate ) : ?>
						<strong style="color:#00622a;"><?php esc_html_e( 'FREE', 'pkwy-mux' ); ?></strong>
					<?php else : ?>
						$<?php echo esc_html( number_format( $rate, 6 ) ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<h3><?php esc_html_e( 'For the real number', 'pkwy-mux' ); ?></h3>
<p>
	<a href="https://dashboard.mux.com/billing" target="_blank" rel="noopener" class="button button-primary"><?php esc_html_e( 'Open Mux Billing Breakdown &rarr;', 'pkwy-mux' ); ?></a>
</p>
<p class="description" style="max-width:780px;">
	<?php esc_html_e( 'Mux\'s Billing Breakdown shows your last six billing cycles, with charts of committed charges, overages, credits, and tax. The estimate above is a static calculation from this site\'s metadata against published rates — your actual bill includes cold-storage discounts, free-tier credits, volume discounts, and any plan you\'re on (PAYG, Launch credits, Scale credits, custom).', 'pkwy-mux' ); ?>
</p>

<p class="description" style="margin-top:24px; opacity:0.7;">
	<?php
	printf(
		/* translators: %s ISO date */
		esc_html__( 'Pricing tables last verified against Mux\'s published rates: %s.', 'pkwy-mux' ),
		esc_html( $est['last_verified'] )
	);
	?>
</p>
</div>
