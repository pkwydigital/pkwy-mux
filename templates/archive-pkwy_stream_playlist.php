<?php
/**
 * Stream Playlist archive — Salient-styled responsive grid, mirrors the
 * stream archive template with a few differences:
 *   - Each card shows a "playlist" stack icon as a fallback thumbnail.
 *   - The duration badge is replaced with an item-count badge.
 *
 * Themes can override this file by dropping `archive-pkwy_stream_playlist.php`
 * into the theme root.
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

$tax_label = post_type_archive_title( '', false );
$tax_desc  = function_exists( 'get_the_post_type_description' ) ? (string) get_the_post_type_description() : '';
?>

<div class="container-wrap pkwy-mux-archive-wrap pkwy-mux-archive-wrap--playlist">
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
							$post_id = get_the_ID();

							// Count playlist items.
							$items   = function_exists( 'get_field' ) ? get_field( 'pkwy_playlist_items', $post_id ) : array();
							if ( ! is_array( $items ) ) { $items = array(); }
							$count   = 0;
							$first_stream_id = 0;
							foreach ( $items as $r ) {
								if ( ! empty( $r['stream'] ) ) {
									$count++;
									if ( 0 === $first_stream_id ) {
										$first_stream_id = (int) $r['stream'];
									}
								}
							}

							// Resolve thumbnail: featured image > first stream's poster > none.
							$thumb       = '';
							$hover_thumb = '';
							if ( has_post_thumbnail() ) {
								$thumb = (string) get_the_post_thumbnail_url( $post_id, 'large' );
							} elseif ( $first_stream_id > 0 ) {
								$first_pb = (string) get_post_meta( $first_stream_id, PKWY_MUX_META_PLAYBACK_ID, true );
								$first_mt = (string) get_post_meta( $first_stream_id, PKWY_MUX_META_MEDIA_TYPE, true );
								if ( '' !== $first_pb && 'audio' !== $first_mt ) {
									$thumb = \PKWY_MUX\Render::poster_url( $first_stream_id, $first_pb, array(
										'sources' => array( 'mux' ),
										'width'   => 800,
										'context' => 'archive',
									) );
									if ( \PKWY_MUX\Render::stream_thumb_animated( $first_stream_id ) ) {
										$hover_thumb = \PKWY_MUX\Render::mux_thumbnail_url( $first_pb, array(
											'width'    => 800,
											'time'     => \PKWY_MUX\Render::stream_thumb_time( $first_stream_id ),
											'fit_mode' => \PKWY_MUX\Render::stream_thumb_fit( $first_stream_id ),
											'animated' => true,
										) );
									}
								}
							}

							$classes = array( 'pkwy-mux-archive-item', 'pkwy-mux-archive-item--playlist' );
							if ( '' === $thumb ) {
								$classes[] = 'pkwy-mux-archive-item--no-thumb';
							}
							?>
							<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
								<?php do_action( 'pkwy_mux_before_archive_card', $post_id, PKWY_MUX_CPT_STREAM_PLAYLIST ); ?>
								<a href="<?php the_permalink(); ?>" class="pkwy-mux-archive-item__link">
									<div class="pkwy-mux-archive-item__thumb"
										<?php if ( '' !== $thumb ) : ?>
											style="background-image: url('<?php echo esc_url( $thumb ); ?>');"
										<?php endif; ?>
										<?php if ( '' !== $hover_thumb ) : ?>
											data-pkwy-mux-hover-poster="<?php echo esc_url( $hover_thumb ); ?>"
											data-pkwy-mux-still-poster="<?php echo esc_url( $thumb ); ?>"
										<?php endif; ?>>
										<?php if ( '' === $thumb ) : ?>
											<svg class="pkwy-mux-archive-item__playlist-icon" xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<line x1="8" y1="6" x2="21" y2="6"></line>
												<line x1="8" y1="12" x2="21" y2="12"></line>
												<line x1="8" y1="18" x2="21" y2="18"></line>
												<polygon points="3 5 6 7 3 9 3 5"></polygon>
												<polygon points="3 11 6 13 3 15 3 11"></polygon>
												<polygon points="3 17 6 19 3 21 3 17"></polygon>
											</svg>
										<?php endif; ?>

										<span class="pkwy-mux-archive-item__duration pkwy-mux-archive-item__count">
											<?php
											printf(
												/* translators: %d number of streams */
												esc_html( _n( '%d stream', '%d streams', $count, 'pkwy-mux' ) ),
												(int) $count
											);
											?>
										</span>
									</div>
									<h3 class="pkwy-mux-archive-item__title"><?php the_title(); ?></h3>
									<?php if ( has_excerpt() ) : ?>
										<p class="pkwy-mux-archive-item__excerpt"><?php echo esc_html( get_the_excerpt() ); ?></p>
									<?php endif; ?>
								</a>
								<?php do_action( 'pkwy_mux_after_archive_card', $post_id, PKWY_MUX_CPT_STREAM_PLAYLIST ); ?>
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

					<p class="pkwy-mux-archive__empty"><?php esc_html_e( 'No playlists yet.', 'pkwy-mux' ); ?></p>

				<?php endif; ?>

			</div>
		</div>
	</div>
</div>

<?php
get_footer();
