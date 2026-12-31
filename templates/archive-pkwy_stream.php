<?php
/**
 * Stream archive — Salient-styled responsive grid.
 *
 * Themes can override this file by dropping `archive-pkwy_stream.php` into
 * their theme root.
 *
 * @package PKWY_MUX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Make sure the player CSS (which scopes the grid styles) is loaded.
if ( wp_style_is( 'pkwy-mux-player-css', 'registered' ) ) {
	wp_enqueue_style( 'pkwy-mux-player-css' );
}

get_header();

$tax_label = post_type_archive_title( '', false );
$tax_desc  = '';
if ( function_exists( 'get_the_post_type_description' ) ) {
	$tax_desc = (string) get_the_post_type_description();
}
?>

<div class="container-wrap pkwy-mux-archive-wrap">
	<div class="container main-content">
		<div class="row">
			<div class="col span_12 pkwy-mux-archive">

				<header class="pkwy-mux-archive__header">
					<h1 class="pkwy-mux-archive__title"><?php echo esc_html( $tax_label ); ?></h1>
					<?php if ( '' !== $tax_desc ) : ?>
						<div class="pkwy-mux-archive__desc"><?php echo wp_kses_post( $tax_desc ); ?></div>
					<?php endif; ?>
				</header>

				<?php if ( have_posts() ) : ?>

					<ul class="pkwy-mux-archive-grid">
						<?php while ( have_posts() ) :
							the_post();

							$post_id     = get_the_ID();
							$playback_id = (string) get_post_meta( $post_id, PKWY_MUX_META_PLAYBACK_ID, true );
							$media_type  = (string) get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true );
							$duration    = (float) get_post_meta( $post_id, PKWY_MUX_META_DURATION, true );

							// Resolve thumbnail: featured image > MUX thumbnail > none.
							$thumb = '';
							if ( has_post_thumbnail() ) {
								$thumb = (string) get_the_post_thumbnail_url( $post_id, 'large' );
							} elseif ( '' !== $playback_id && 'audio' !== $media_type ) {
								$thumb = \PKWY_MUX\Render::mux_thumbnail_url( $playback_id, array(
									'width'    => 800,
									'time'     => \PKWY_MUX\Render::stream_thumb_time( $post_id ),
									'fit_mode' => \PKWY_MUX\Render::stream_thumb_fit( $post_id ),
								) );
							}

							// Animated hover-preview URL — only emitted when the
							// editor opted in via the thumbnail picker. JS swaps
							// the background-image on mouseenter and back on
							// mouseleave.
							$hover_thumb = '';
							if ( '' !== $playback_id && 'audio' !== $media_type
								&& \PKWY_MUX\Render::stream_thumb_animated( $post_id )
							) {
								$hover_thumb = \PKWY_MUX\Render::mux_thumbnail_url( $playback_id, array(
									'width'    => 800,
									'time'     => \PKWY_MUX\Render::stream_thumb_time( $post_id ),
									'fit_mode' => \PKWY_MUX\Render::stream_thumb_fit( $post_id ),
									'animated' => true,
								) );
							}

							$classes = array( 'pkwy-mux-archive-item' );
							if ( '' !== $media_type ) {
								$classes[] = 'pkwy-mux-archive-item--' . sanitize_html_class( $media_type );
							}
							if ( '' === $thumb ) {
								$classes[] = 'pkwy-mux-archive-item--no-thumb';
							}

							// Format duration as M:SS.
							$dur_fmt = '';
							if ( $duration > 0 ) {
								$mins    = floor( $duration / 60 );
								$secs    = (int) ( $duration - ( $mins * 60 ) );
								$dur_fmt = sprintf( '%d:%02d', $mins, $secs );
							}
							?>
							<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
								<a href="<?php the_permalink(); ?>" class="pkwy-mux-archive-item__link">
									<div class="pkwy-mux-archive-item__thumb"
										<?php if ( '' !== $thumb ) : ?>
											style="background-image: url('<?php echo esc_url( $thumb ); ?>');"
										<?php endif; ?>
										<?php if ( '' !== $hover_thumb ) : ?>
											data-pkwy-mux-hover-poster="<?php echo esc_url( $hover_thumb ); ?>"
											data-pkwy-mux-still-poster="<?php echo esc_url( $thumb ); ?>"
										<?php endif; ?>>
										<?php if ( 'audio' === $media_type ) : ?>
											<svg class="pkwy-mux-archive-item__audio-icon" xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<path d="M9 18V5l12-2v13"></path>
												<circle cx="6" cy="18" r="3"></circle>
												<circle cx="18" cy="16" r="3"></circle>
											</svg>
										<?php endif; ?>

										<?php if ( '' !== $dur_fmt ) : ?>
											<span class="pkwy-mux-archive-item__duration"><?php echo esc_html( $dur_fmt ); ?></span>
										<?php endif; ?>
									</div>
									<h3 class="pkwy-mux-archive-item__title"><?php the_title(); ?></h3>
									<?php if ( has_excerpt() ) : ?>
										<p class="pkwy-mux-archive-item__excerpt"><?php echo esc_html( get_the_excerpt() ); ?></p>
									<?php endif; ?>
								</a>
							</li>
						<?php endwhile; ?>
					</ul>

					<nav class="pkwy-mux-archive__pagination">
						<?php
						the_posts_pagination(
							array(
								'mid_size'  => 1,
								'prev_text' => esc_html__( '&laquo; Newer', 'pkwy-mux' ),
								'next_text' => esc_html__( 'Older &raquo;', 'pkwy-mux' ),
							)
						);
						?>
					</nav>

				<?php else : ?>

					<p class="pkwy-mux-archive__empty"><?php esc_html_e( 'No streams yet.', 'pkwy-mux' ); ?></p>

				<?php endif; ?>

			</div>
		</div>
	</div>
</div>

<?php
get_footer();
