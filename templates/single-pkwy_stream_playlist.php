<?php
/**
 * Stream Playlist single — full-width, sidebar-free, Salient-styled.
 *
 * Same three-section structure as single-pkwy_stream.php:
 *   1. Title section (container-bound)
 *   2. Playlist items section (container-bound, vertical list of players)
 *   3. Body section (container-bound — WPBakery rows in the_content honor
 *      their In Container / Full Width Type setting here)
 *
 * Themes can override this file by dropping `single-pkwy_stream_playlist.php`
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

while ( have_posts() ) :
	the_post();

	$post_id     = get_the_ID();
	$archive_url = get_post_type_archive_link( PKWY_MUX_CPT_STREAM_PLAYLIST );

	$rows = function_exists( 'get_field' ) ? get_field( 'pkwy_playlist_items', $post_id ) : array();
	if ( ! is_array( $rows ) ) { $rows = array(); }
	$item_count = count( array_filter( $rows, function ( $r ) { return ! empty( $r['stream'] ); } ) );
	?>

	<div class="pkwy-mux-single-wrap pkwy-mux-playlist-single">

		<!-- 1. Title section: container-bound -->
		<div class="container-wrap pkwy-mux-single__top">
			<div class="container main-content">
				<div class="row">
					<div class="col span_12">
						<header class="pkwy-mux-single__header">
							<?php if ( $archive_url ) : ?>
								<p class="pkwy-mux-single__crumb">
									<a href="<?php echo esc_url( $archive_url ); ?>">&laquo; <?php esc_html_e( 'All Playlists', 'pkwy-mux' ); ?></a>
								</p>
							<?php endif; ?>
							<h1 class="pkwy-mux-single__title"><?php the_title(); ?></h1>
							<p class="pkwy-mux-single__terms">
								<?php
								printf(
									/* translators: %d number of items */
									esc_html( _n( '%d stream', '%d streams', $item_count, 'pkwy-mux' ) ),
									(int) $item_count
								);
								?>
								<?php
								$terms = get_the_terms( $post_id, PKWY_MUX_TAX_CATEGORY );
								if ( is_array( $terms ) && ! empty( $terms ) && ! is_wp_error( $terms ) ) :
									echo ' &middot; ';
									$names = array();
									foreach ( $terms as $t ) {
										$names[] = '<a href="' . esc_url( get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>';
									}
									echo wp_kses_post( implode( ' &middot; ', $names ) );
								endif;
								?>
							</p>
						</header>
					</div>
				</div>
			</div>
		</div>

		<!-- 2. Playlist items section: each item rendered via Render::stream -->
		<?php if ( $item_count > 0 ) : ?>
			<div class="container-wrap pkwy-mux-playlist-single__items">
				<div class="container main-content">
					<div class="row">
						<div class="col span_12">
							<ol class="pkwy-mux-playlist__items pkwy-mux-playlist--vertical">
								<?php
								$index = 0;
								foreach ( $rows as $row ) :
									$stream_id = isset( $row['stream'] ) ? (int) $row['stream'] : 0;
									if ( $stream_id <= 0 ) { continue; }
									$index++;

									$override = isset( $row['display_override'] ) ? sanitize_key( $row['display_override'] ) : 'inherit';
									$display  = ( 'inherit' === $override ) ? 'auto' : $override;

									$item_args = array(
										'display'  => $display,
										'autoplay' => isset( $row['autoplay'] ) ? (bool) $row['autoplay'] : false,
										'muted'    => isset( $row['muted'] )    ? (bool) $row['muted']    : false,
										'loop'     => isset( $row['loop'] )     ? (bool) $row['loop']     : false,
									);
									$title = get_the_title( $stream_id );
									?>
									<li class="pkwy-mux-playlist__item">
										<div class="pkwy-mux-playlist__item-head">
											<span class="pkwy-mux-playlist__item-num"><?php echo (int) $index; ?>.</span>
											<?php if ( '' !== $title ) : ?>
												<h3 class="pkwy-mux-playlist__title">
													<a href="<?php echo esc_url( get_permalink( $stream_id ) ); ?>"><?php echo esc_html( $title ); ?></a>
												</h3>
											<?php endif; ?>
										</div>
										<?php echo \PKWY_MUX\Render::stream( $stream_id, $item_args ); ?>
									</li>
								<?php endforeach; ?>
							</ol>
						</div>
					</div>
				</div>
			</div>
		<?php elseif ( current_user_can( 'edit_post', $post_id ) ) : ?>
			<div class="container-wrap">
				<div class="container main-content">
					<div class="row">
						<div class="col span_12">
							<div class="pkwy-mux-placeholder pkwy-mux-placeholder--pending">
								<?php esc_html_e( 'PKWY MUX: this playlist has no streams yet. Add some via the Playlist Items field on the edit screen.', 'pkwy-mux' ); ?>
							</div>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<!-- 3. Body section: container-bound (WPBakery rows respect Type setting). -->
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
								<div class="pkwy-mux-single__excerpt"><?php the_excerpt(); ?></div>
							<?php endif; ?>

							<?php if ( $has_body ) : ?>
								<div class="pkwy-mux-single__content"><?php the_content(); ?></div>
							<?php endif; ?>

							<?php if ( $archive_url ) : ?>
								<footer class="pkwy-mux-single__footer">
									<a class="pkwy-mux-single__back-link" href="<?php echo esc_url( $archive_url ); ?>">
										&laquo; <?php esc_html_e( 'Back to all playlists', 'pkwy-mux' ); ?>
									</a>
								</footer>
							<?php endif; ?>

						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>

	</div>

	<?php
endwhile;

get_footer();
