<?php
/**
 * Stream single — full-width player section, container-bound text sections.
 *
 * Three sections, each in the right wrapper for its job:
 *
 *   1. Title section — inside Salient's `.container-wrap > .container.main-content`
 *      so it lines up with WPBakery rows below it.
 *   2. Player section — full-width breakout (own wrapper, no .container) so
 *      the video can go edge-to-edge regardless of the title alignment.
 *   3. Body section (excerpt + the_content + back-link) — inside Salient's
 *      `.container-wrap > .container.main-content > .row > .col.span_12`.
 *      Crucially, this is what WPBakery rows in the post content rely on
 *      to honor their "In Container" / "Full Width" Type setting.
 *
 * Themes can override this file by dropping `single-pkwy_stream.php` into
 * the theme root.
 *
 * Note: WordPress includes templates with plain `include`, which doesn't
 * inherit the plugin's namespace. Use fully-qualified class names like
 * `\PKWY_MUX\Render::stream()`.
 *
 * @package PKWY_MUX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( wp_style_is( 'pkwy-mux-player-css', 'registered' ) ) {
	wp_enqueue_style( 'pkwy-mux-player-css' );
}

get_header();

while ( have_posts() ) :
	the_post();

	$post_id     = get_the_ID();
	$playback_id = (string) get_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, true );
	$media_type  = (string) get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true );
	$archive_url = get_post_type_archive_link( PKWY_MUX_CPT_STREAM );
	$mtype_class = 'pkwy-mux-single--' . sanitize_html_class( '' !== $media_type ? $media_type : 'video' );
	?>

	<div class="pkwy-mux-single-wrap <?php echo esc_attr( $mtype_class ); ?>">

		<?php do_action( 'pkwy_mux_before_title', $post_id, PKWY_MUX_CPT_STREAM ); ?>
		<!-- 1. Title section: container-bound -->
		<div class="container-wrap pkwy-mux-single__top">
			<div class="container main-content">
				<div class="row">
					<div class="col span_12">
						<header class="pkwy-mux-single__header">
							<?php if ( $archive_url ) : ?>
								<p class="pkwy-mux-single__crumb">
									<a href="<?php echo esc_url( $archive_url ); ?>">&laquo; <?php esc_html_e( 'All Streams', 'pkwy-mux' ); ?></a>
								</p>
							<?php endif; ?>
							<h1 class="pkwy-mux-single__title"><?php the_title(); ?></h1>
							<?php
							$terms = get_the_terms( $post_id, PKWY_MUX_TAX_CATEGORY );
							if ( is_array( $terms ) && ! empty( $terms ) && ! is_wp_error( $terms ) ) :
								?>
								<p class="pkwy-mux-single__terms">
									<?php
									$names = array();
									foreach ( $terms as $t ) {
										$names[] = '<a href="' . esc_url( get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>';
									}
									echo wp_kses_post( implode( ' &middot; ', $names ) );
									?>
								</p>
							<?php endif; ?>
						</header>
					</div>
				</div>
			</div>
		</div>
		<?php do_action( 'pkwy_mux_after_title', $post_id, PKWY_MUX_CPT_STREAM ); ?>

		<?php do_action( 'pkwy_mux_before_player', $post_id, PKWY_MUX_CPT_STREAM ); ?>
		<!-- 2. Player section: full-width breakout -->
		<?php if ( '' !== $playback_id ) : ?>
			<div class="pkwy-mux-single__player-wrap">
				<div class="pkwy-mux-single__player">
					<?php
					echo \PKWY_MUX\Render::stream(
						$post_id,
						array(
							'display' => 'auto',
						)
					);
					?>
				</div>
			</div>
		<?php elseif ( current_user_can( 'edit_post', $post_id ) ) : ?>
			<div class="container-wrap">
				<div class="container main-content">
					<div class="row">
						<div class="col span_12">
							<?php $status = (string) get_post_meta( $post_id, PKWY_MUX_META_STATUS, true ); ?>
							<div class="pkwy-mux-placeholder pkwy-mux-placeholder--pending">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s mux status */
										__( 'PKWY MUX: stream is not ready yet (%s).', 'pkwy-mux' ),
										$status ? $status : 'no upload'
									)
								);
								?>
							</div>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>
		<?php do_action( 'pkwy_mux_after_player', $post_id, PKWY_MUX_CPT_STREAM ); ?>

		<?php do_action( 'pkwy_mux_before_body', $post_id, PKWY_MUX_CPT_STREAM ); ?>
		<!-- 3. Body section: container-bound — WPBakery rows in the_content
		     rely on this wrapper to honor their In Container vs Full Width setting. -->
		<?php
		$has_excerpt = has_excerpt();
		$body_raw    = get_the_content();
		$has_body    = '' !== trim( wp_strip_all_tags( (string) $body_raw ) );
		if ( $has_excerpt || $has_body || $archive_url ) :
			?>
			<div class="container-wrap pkwy-mux-single__body">
				<div class="container main-content">
					<div class="row">
						<div class="col span_12">

							<?php if ( $has_excerpt ) : ?>
								<div class="pkwy-mux-single__excerpt">
									<?php the_excerpt(); ?>
								</div>
							<?php endif; ?>

							<?php if ( $has_body ) : ?>
								<div class="pkwy-mux-single__content">
									<?php the_content(); ?>
								</div>
							<?php endif; ?>

							<?php if ( $archive_url ) : ?>
								<footer class="pkwy-mux-single__footer">
									<a class="pkwy-mux-single__back-link" href="<?php echo esc_url( $archive_url ); ?>">
										&laquo; <?php esc_html_e( 'Back to all streams', 'pkwy-mux' ); ?>
									</a>
								</footer>
							<?php endif; ?>

						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>
		<?php do_action( 'pkwy_mux_after_body', $post_id, PKWY_MUX_CPT_STREAM ); ?>

	</div>

	<?php
endwhile;

get_footer();
