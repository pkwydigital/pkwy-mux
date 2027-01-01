<?php
/**
 * Stream CPT + shared taxonomies.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CPT_Stream {

	public function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'manage_' . PKWY_MUX_CPT_STREAM . '_posts_columns', array( $this, 'admin_columns' ) );
		add_action( 'manage_' . PKWY_MUX_CPT_STREAM . '_posts_custom_column', array( $this, 'admin_columns_render' ), 10, 2 );

		// List-table status filter + row action + sort.
		add_action( 'restrict_manage_posts', array( $this, 'admin_status_filter' ) );
		add_filter( 'parse_query', array( $this, 'admin_apply_status_filter' ) );
		add_filter( 'post_row_actions', array( $this, 'admin_row_actions' ), 10, 2 );
		add_filter( 'manage_edit-' . PKWY_MUX_CPT_STREAM . '_sortable_columns', array( $this, 'admin_sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'admin_apply_sort' ) );

		// "Sync now" handler (single + bulk).
		add_action( 'admin_post_pkwy_mux_sync_one', array( $this, 'handle_sync_one' ) );
		add_action( 'admin_post_pkwy_mux_sync_all_pending', array( $this, 'handle_sync_all_pending' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );

		// Quality-tier mismatch notice + dismiss handler.
		add_action( 'admin_notices', array( $this, 'admin_notice_quality_mismatch' ) );
		add_action( 'admin_post_pkwy_mux_dismiss_quality_notice', array( $this, 'handle_dismiss_quality_notice' ) );

		// Honor the per-stream "Hidden" flag on the public archive, search,
		// taxonomy, and feed queries. The flag promises: "Excluded from the
		// public archive and search results. It can still be embedded by
		// ID/slug." Implementing the exclusion as a meta_query filter on
		// public main queries — admin / REST queries are untouched.
		add_action( 'pre_get_posts', array( $this, 'exclude_hidden_streams' ) );
		add_filter( 'rest_' . PKWY_MUX_CPT_STREAM . '_query', array( $this, 'rest_exclude_hidden' ) );
		add_filter( 'rest_post_search_query', array( $this, 'rest_exclude_hidden' ) );

		// Hidden flag in the list-table column — editors need to see at a
		// glance which streams are excluded from public listings.
		add_filter( 'manage_' . PKWY_MUX_CPT_STREAM . '_posts_columns', array( $this, 'admin_columns_add_hidden' ) );
		add_action( 'manage_' . PKWY_MUX_CPT_STREAM . '_posts_custom_column', array( $this, 'admin_columns_render_hidden' ), 10, 2 );

		// Permanent-delete hook: when an editor empties the trash (or when a
		// post is force-deleted with `force=true`), drop the matching asset on
		// Mux as well. We do NOT hook on `wp_trash_post` — moving a post to
		// the trash is reversible from the WP admin and shouldn't take an
		// irreversible action on Mux. The asset stays until the trash is
		// emptied, giving editors a recovery window.
		add_action( 'before_delete_post', array( $this, 'handle_before_delete_post' ), 10, 2 );
	}

	/**
	 * Registers the Stream CPT and its two taxonomies.
	 *
	 * Static so it can be called from the activation hook before
	 * the Plugin class is wired up.
	 */
	public static function register() {

		$args = array(
			'labels'              => array(
				'name'                  => __( 'Streams', 'pkwy-mux' ),
				'singular_name'         => __( 'Stream', 'pkwy-mux' ),
				'menu_name'             => __( 'Streams', 'pkwy-mux' ),
				'add_new'               => __( 'Add New', 'pkwy-mux' ),
				'add_new_item'          => __( 'Add New Stream', 'pkwy-mux' ),
				'edit_item'             => __( 'Edit Stream', 'pkwy-mux' ),
				'new_item'              => __( 'New Stream', 'pkwy-mux' ),
				'view_item'             => __( 'View Stream', 'pkwy-mux' ),
				'view_items'            => __( 'View Streams', 'pkwy-mux' ),
				'search_items'          => __( 'Search Streams', 'pkwy-mux' ),
				'not_found'             => __( 'No streams found.', 'pkwy-mux' ),
				'not_found_in_trash'    => __( 'No streams found in Trash.', 'pkwy-mux' ),
				'all_items'             => __( 'All Streams', 'pkwy-mux' ),
				'archives'              => __( 'Stream Archives', 'pkwy-mux' ),
				'attributes'            => __( 'Stream Attributes', 'pkwy-mux' ),
				'insert_into_item'      => __( 'Insert into stream', 'pkwy-mux' ),
				'uploaded_to_this_item' => __( 'Uploaded to this stream', 'pkwy-mux' ),
				'item_published'        => __( 'Stream published.', 'pkwy-mux' ),
				'item_updated'          => __( 'Stream updated.', 'pkwy-mux' ),
			),
			'public'              => true,
			'publicly_queryable'  => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => true,
			'menu_position'       => 21,
			'menu_icon'           => 'dashicons-video-alt3',
			'has_archive'         => 'streams',
			'rewrite'             => array(
				'slug'       => 'streams',
				'with_front' => false,
			),
			'hierarchical'        => false,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'supports'            => array(
				'title',
				'editor',
				'excerpt',
				'thumbnail',
				'author',
				'custom-fields',
				'revisions',
				'page-attributes',
			),
		);
		$filtered = apply_filters( 'pkwy_mux_stream_post_type_args', $args );
		register_post_type( PKWY_MUX_CPT_STREAM, is_array( $filtered ) ? $filtered : $args );

		register_taxonomy(
			PKWY_MUX_TAX_CATEGORY,
			array( PKWY_MUX_CPT_STREAM, PKWY_MUX_CPT_STREAM_PLAYLIST ),
			array(
				'labels'            => array(
					'name'          => __( 'Stream Categories', 'pkwy-mux' ),
					'singular_name' => __( 'Stream Category', 'pkwy-mux' ),
					'all_items'     => __( 'All Categories', 'pkwy-mux' ),
					'edit_item'     => __( 'Edit Category', 'pkwy-mux' ),
					'view_item'     => __( 'View Category', 'pkwy-mux' ),
					'update_item'   => __( 'Update Category', 'pkwy-mux' ),
					'add_new_item'  => __( 'Add New Category', 'pkwy-mux' ),
					'new_item_name' => __( 'New Category', 'pkwy-mux' ),
					'search_items'  => __( 'Search Categories', 'pkwy-mux' ),
				),
				'hierarchical'      => true,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'stream-category' ),
			)
		);

		register_taxonomy(
			PKWY_MUX_TAX_TAG,
			array( PKWY_MUX_CPT_STREAM, PKWY_MUX_CPT_STREAM_PLAYLIST ),
			array(
				'labels'            => array(
					'name'          => __( 'Stream Tags', 'pkwy-mux' ),
					'singular_name' => __( 'Stream Tag', 'pkwy-mux' ),
				),
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'stream-tag' ),
			)
		);
	}

	public function admin_columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['pkwy_status']     = __( 'MUX Status', 'pkwy-mux' );
				$new['pkwy_media_type'] = __( 'Type', 'pkwy-mux' );
				$new['pkwy_duration']   = __( 'Duration', 'pkwy-mux' );
			}
		}
		return $new;
	}

	public function admin_columns_render( $col, $post_id ) {
		switch ( $col ) {
			case 'pkwy_status':
				$status = get_post_meta( $post_id, PKWY_MUX_META_STATUS, true );
				if ( ! $status ) {
					$status = '—';
				}
				echo '<span class="pkwy-mux-status pkwy-mux-status--' . esc_attr( sanitize_html_class( $status ) ) . '">' . esc_html( $status ) . '</span>';
				break;

			case 'pkwy_media_type':
				$type = get_post_meta( $post_id, PKWY_MUX_META_MEDIA_TYPE, true );
				echo esc_html( $type ? ucfirst( $type ) : '—' );
				break;

			case 'pkwy_duration':
				$dur = (float) get_post_meta( $post_id, PKWY_MUX_META_DURATION, true );
				if ( $dur > 0 ) {
					$mins = floor( $dur / 60 );
					$secs = (int) ( $dur - ( $mins * 60 ) );
					echo esc_html( sprintf( '%d:%02d', $mins, $secs ) );
				} else {
					echo '—';
				}
				break;
		}
	}

	// -------------------------------------------------------------------------
	// List-table filter / row actions / bulk sync handlers.
	// -------------------------------------------------------------------------

	public function admin_status_filter() {
		global $typenow;
		if ( PKWY_MUX_CPT_STREAM !== $typenow ) { return; }

		$current = isset( $_GET['pkwy_mux_status'] ) ? sanitize_key( $_GET['pkwy_mux_status'] ) : '';
		$choices = array(
			'ready'         => __( 'Ready', 'pkwy-mux' ),
			'preparing'     => __( 'Preparing', 'pkwy-mux' ),
			'asset_created' => __( 'Asset created', 'pkwy-mux' ),
			'waiting'       => __( 'Waiting for upload', 'pkwy-mux' ),
			'errored'       => __( 'Errored', 'pkwy-mux' ),
		);
		?>
		<select name="pkwy_mux_status">
			<option value=""><?php esc_html_e( 'All MUX statuses', 'pkwy-mux' ); ?></option>
			<?php foreach ( $choices as $val => $label ) : ?>
				<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $current, $val ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>

		<?php
		// "Sync all pending" button next to the filter dropdown.
		$sync_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=pkwy_mux_sync_all_pending' ),
			'pkwy_mux_sync_all_pending'
		);
		?>
		<a href="<?php echo esc_url( $sync_url ); ?>" class="button"><?php esc_html_e( 'Sync all pending with MUX', 'pkwy-mux' ); ?></a>
		<?php
	}

	public function admin_apply_status_filter( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow ) { return; }
		if ( empty( $_GET['post_type'] ) || PKWY_MUX_CPT_STREAM !== $_GET['post_type'] ) { return; }
		if ( empty( $_GET['pkwy_mux_status'] ) ) { return; }

		$status = sanitize_key( $_GET['pkwy_mux_status'] );
		$mq     = (array) $query->get( 'meta_query' );
		$mq[]   = array(
			'key'     => PKWY_MUX_META_STATUS,
			'value'   => $status,
			'compare' => '=',
		);
		$query->set( 'meta_query', $mq );
	}

	public function admin_sortable_columns( $cols ) {
		$cols['pkwy_status']     = 'pkwy_status';
		$cols['pkwy_media_type'] = 'pkwy_media_type';
		$cols['pkwy_duration']   = 'pkwy_duration';
		return $cols;
	}

	public function admin_apply_sort( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) { return; }
		if ( PKWY_MUX_CPT_STREAM !== $query->get( 'post_type' ) ) { return; }
		$ob = $query->get( 'orderby' );
		switch ( $ob ) {
			case 'pkwy_status':
				$query->set( 'meta_key', PKWY_MUX_META_STATUS );
				$query->set( 'orderby', 'meta_value' );
				break;
			case 'pkwy_media_type':
				$query->set( 'meta_key', PKWY_MUX_META_MEDIA_TYPE );
				$query->set( 'orderby', 'meta_value' );
				break;
			case 'pkwy_duration':
				$query->set( 'meta_key', PKWY_MUX_META_DURATION );
				$query->set( 'orderby', 'meta_value_num' );
				break;
		}
	}

	public function admin_row_actions( $actions, $post ) {
		if ( PKWY_MUX_CPT_STREAM !== $post->post_type ) {
			return $actions;
		}
		if ( ! Capabilities::can_edit_stream( $post->ID ) ) {
			return $actions;
		}
		$status = get_post_meta( $post->ID, PKWY_MUX_META_STATUS, true );
		if ( ! in_array( $status, array( 'waiting', 'asset_created', 'preparing', 'errored' ), true ) ) {
			return $actions;
		}
		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=pkwy_mux_sync_one&post=' . $post->ID ),
			'pkwy_mux_sync_one_' . $post->ID
		);
		$actions['pkwy_mux_sync'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Sync with MUX', 'pkwy-mux' ) . '</a>';
		return $actions;
	}

	public function handle_sync_one() {
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		check_admin_referer( 'pkwy_mux_sync_one_' . $post_id );
		if ( $post_id <= 0 || ! Capabilities::can_edit_stream( $post_id ) ) {
			wp_die( esc_html__( 'Forbidden', 'pkwy-mux' ) );
		}
		Asset_Sync::sync_one( $post_id );
		set_transient(
			'pkwy_mux_admin_notice_' . get_current_user_id(),
			array( 'type' => 'success', 'message' => sprintf(
				/* translators: %d post ID */
				__( 'Synced stream #%d with MUX.', 'pkwy-mux' ),
				$post_id
			) ),
			60
		);
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM ) );
		exit;
	}

	public function handle_sync_all_pending() {
		check_admin_referer( 'pkwy_mux_sync_all_pending' );
		if ( ! Capabilities::can_upload() ) {
			wp_die( esc_html__( 'Forbidden', 'pkwy-mux' ) );
		}
		Asset_Sync::run();
		set_transient(
			'pkwy_mux_admin_notice_' . get_current_user_id(),
			array( 'type' => 'success', 'message' => __( 'Pending streams refreshed from MUX.', 'pkwy-mux' ) ),
			60
		);
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM ) );
		exit;
	}

	/**
	 * Permanent-delete hook. Fires when a Stream post is being purged from the
	 * trash (or force-deleted). Calls Mux DELETE so we don't leave orphan
	 * assets accruing storage charges. Treated best-effort: a Mux failure
	 * doesn't block the WP delete — the post still goes away, and the asset
	 * can be cleaned up in Mux's dashboard if needed. A video another stream
	 * still uses is kept.
	 */
	public function handle_before_delete_post( $post_id, $post = null ) {
		if ( null === $post ) {
			$post = get_post( $post_id );
		}
		if ( ! $post || PKWY_MUX_CPT_STREAM !== $post->post_type ) {
			return;
		}
		$asset_id = (string) get_post_meta( $post_id, PKWY_MUX_META_ASSET_ID, true );
		if ( '' === $asset_id ) {
			return;
		}
		$client = new Mux_Client();
		if ( ! $client->is_configured() ) {
			return;
		}
		$others = self::other_streams_using( $asset_id, $post_id );
		if ( array() !== $others ) {
			set_transient(
				'pkwy_mux_admin_notice_' . get_current_user_id(),
				null === $others
					? array(
						'type'    => 'error',
						/* translators: %s asset id */
						'message' => sprintf( __( 'Mux asset %s was kept: could not check whether another stream uses it. If none does, delete it in the Mux dashboard.', 'pkwy-mux' ), $asset_id ),
					)
					: array(
						'type'    => 'success',
						/* translators: %s stream titles */
						'message' => sprintf( __( 'The stream was deleted. Its video was kept on Mux because it is also used by: %s.', 'pkwy-mux' ), self::stream_names( $others ) ),
					),
				60
			);
			return;
		}
		$resp = $client->delete_asset( $asset_id );
		if ( is_wp_error( $resp ) ) {
			$data   = $resp->get_error_data();
			$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 0;
			// Surface non-404 failures as a transient admin notice; the trash
			// emptying continues either way.
			if ( 404 !== $status ) {
				set_transient(
					'pkwy_mux_admin_notice_' . get_current_user_id(),
					array(
						'type'    => 'error',
						'message' => sprintf(
							/* translators: 1: asset id, 2: error message */
							__( 'Mux asset %1$s could not be deleted automatically: %2$s. Clean it up manually in the Mux dashboard if you need to.', 'pkwy-mux' ),
							$asset_id,
							$resp->get_error_message()
						),
					),
					60
				);
				return;
			}
		}
		do_action( 'pkwy_mux_stream_deleted', (int) $post_id, $asset_id, 'post' );
		set_transient(
			'pkwy_mux_admin_notice_' . get_current_user_id(),
			array(
				'type'    => 'success',
				'message' => sprintf(
					/* translators: %s asset id */
					__( 'Mux asset %s deleted along with the Stream post.', 'pkwy-mux' ),
					$asset_id
				),
			),
			60
		);
	}

	public function admin_notices() {
		$key    = 'pkwy_mux_admin_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}
		delete_transient( $key );
		$cls = ( isset( $notice['type'] ) && 'error' === $notice['type'] ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}

	// -------------------------------------------------------------------------
	// Static helpers.
	// -------------------------------------------------------------------------

	/**
	 * Other posts holding this Mux asset, in any status: one in the trash can
	 * still be restored. Asks the database directly so that no plugin's query
	 * filter can hide one.
	 *
	 * @return int[]|null Null when the check failed; treat the asset as in use.
	 */
	public static function other_streams_using( $asset_id, $post_id ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type <> 'revision' AND p.ID <> %d",
			PKWY_MUX_META_ASSET_ID,
			(string) $asset_id,
			(int) $post_id
		) );
		return '' !== (string) $wpdb->last_error ? null : array_map( 'intval', (array) $ids );
	}

	/** "Title (#12), Other title (#15)". */
	public static function stream_names( array $ids ) {
		$names = array();
		foreach ( $ids as $id ) {
			$names[] = sprintf( '%1$s (#%2$d)', html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' ), $id );
		}
		return implode( ', ', $names );
	}

	/**
	 * Returns true if a Stream is currently audio-only.
	 */
	public static function is_audio( $post_id ) {
		return 'audio' === get_post_meta( (int) $post_id, PKWY_MUX_META_MEDIA_TYPE, true );
	}

	/**
	 * Tentative media-type detection from filename extension. Used only as a
	 * placeholder before the Mux webhook arrives with the authoritative value.
	 */
	public static function media_type_from_filename( $filename ) {
		$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		$audio_exts = array( 'wav', 'mp3', 'm4a', 'flac', 'ogg', 'oga', 'aac' );
		return in_array( $ext, $audio_exts, true ) ? 'audio' : 'video';
	}

	// -------------------------------------------------------------------------
	// Quality tier mismatch notice.
	//
	// Mux pins each asset's pricing tier (basic / plus / premium) at upload
	// time and CAN'T change it in place. When the editor swaps the site-wide
	// default (Settings → General), existing assets keep their old tier and
	// quietly accrue cost at the wrong rate. This notice surfaces the count
	// of mismatches so they can choose to re-upload — or dismiss the notice
	// if the discrepancy is intentional.
	// -------------------------------------------------------------------------

	/**
	 * Returns [ default_tier, mismatch_count, sample_post_ids[] ].
	 * Empty mismatch list when everything matches the default.
	 */
	public static function quality_mismatch_summary() {
		$settings = Plugin::settings();
		$default  = isset( $settings['default_video_quality'] ) ? (string) $settings['default_video_quality'] : 'basic';
		if ( ! in_array( $default, array( 'basic', 'plus', 'premium' ), true ) ) {
			$default = 'basic';
		}

		// Match streams whose stored video_quality is set AND not the default.
		// (Streams uploaded before quality capture started have an empty
		// meta value — we don't count those as mismatches.)
		$q = new \WP_Query( array(
			'post_type'      => PKWY_MUX_CPT_STREAM,
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => PKWY_MUX_META_VIDEO_QUALITY,
					'value'   => '',
					'compare' => '!=',
				),
				array(
					'key'     => PKWY_MUX_META_VIDEO_QUALITY,
					'value'   => $default,
					'compare' => '!=',
				),
			),
		) );

		$ids   = is_array( $q->posts ) ? $q->posts : array();
		$count = count( $ids );
		// Tally per-tier so the notice can show "8 on Plus, 2 on Premium".
		$by_tier = array();
		foreach ( $ids as $sid ) {
			$tier = (string) get_post_meta( $sid, PKWY_MUX_META_VIDEO_QUALITY, true );
			if ( '' === $tier ) { continue; }
			$by_tier[ $tier ] = isset( $by_tier[ $tier ] ) ? $by_tier[ $tier ] + 1 : 1;
		}

		return array(
			'default'   => $default,
			'count'     => $count,
			'by_tier'   => $by_tier,
			'sample_id' => $count > 0 ? (int) $ids[0] : 0,
		);
	}

	public function admin_notice_quality_mismatch() {
		// Only show on Stream-related admin screens — list table + edit
		// + plugin settings. Don't pollute every admin page.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) { return; }
		$is_stream_screen =
			( in_array( $screen->base, array( 'edit', 'post' ), true ) && PKWY_MUX_CPT_STREAM === $screen->post_type )
			|| ( isset( $_GET['page'] ) && 'pkwy-mux-settings' === $_GET['page'] );
		if ( ! $is_stream_screen ) { return; }

		// Per-user dismissal: stored against the current value of the
		// default quality setting, so changing the default re-arms the
		// notice automatically.
		$summary = self::quality_mismatch_summary();
		if ( $summary['count'] <= 0 ) { return; }

		$user_id     = get_current_user_id();
		$dismiss_key = 'pkwy_mux_dismissed_quality_notice_for_' . $summary['default'];
		if ( $user_id > 0 && '1' === (string) get_user_meta( $user_id, $dismiss_key, true ) ) {
			return;
		}

		$pretty_tiers = array();
		foreach ( $summary['by_tier'] as $tier => $n ) {
			$pretty_tiers[] = sprintf( '%d on %s', (int) $n, esc_html( ucfirst( $tier ) ) );
		}
		$tier_breakdown = empty( $pretty_tiers ) ? '' : ' (' . implode( ', ', $pretty_tiers ) . ')';

		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=pkwy_mux_dismiss_quality_notice&for=' . rawurlencode( $summary['default'] ) ),
			'pkwy_mux_dismiss_quality_notice'
		);
		$list_url = admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM );

		echo '<div class="notice notice-warning is-dismissible"><p>';
		printf(
			/* translators: 1: count, 2: per-tier breakdown, 3: default tier, 4: list link, 5: dismiss link */
			wp_kses_post( __( '<strong>PKWY MUX:</strong> %1$d stream(s)%2$s don\'t match your site-wide default tier (<strong>%3$s</strong>). Mux pins each asset\'s tier at upload time and can\'t change it in place — re-upload to switch. <a href="%4$s">View streams</a> · <a href="%5$s">Dismiss for this default</a>', 'pkwy-mux' ) ),
			(int) $summary['count'],
			esc_html( $tier_breakdown ),
			esc_html( ucfirst( $summary['default'] ) ),
			esc_url( $list_url ),
			esc_url( $dismiss_url )
		);
		echo '</p></div>';
	}

	/**
	 * Public-query filter: drop streams flagged as Hidden via the ACF
	 * "Stream Visibility" panel.
	 *
	 * Applies on:
	 *   - the Stream archive (/streams/)
	 *   - taxonomy archives (Stream Categories, Stream Tags)
	 *   - search results
	 *   - feeds
	 *
	 * Does NOT apply on:
	 *   - admin queries (the list table needs to show hidden streams so
	 *     editors can manage them)
	 *   - REST queries (handled by rest_exclude_hidden(), because the editor
	 *     UI talks to wp/v2/pkwy_stream and needs the full set)
	 *   - direct single-stream URL visits (matches YouTube "unlisted"
	 *     semantics — accessible by link, not findable via listings)
	 *   - shortcode / VC element / playlist embeds (the field copy
	 *     explicitly promises embed-by-ID/slug still works)
	 */
	public function exclude_hidden_streams( $query ) {
		if ( is_admin() ) {
			return;
		}
		if ( ! $query->is_main_query() ) {
			return;
		}
		// REST queries set is_main_query()=true on the loop — gate by the
		// REST request flag.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		$is_stream_context =
			$query->is_post_type_archive( PKWY_MUX_CPT_STREAM )
			|| $query->is_tax( array( PKWY_MUX_TAX_CATEGORY, PKWY_MUX_TAX_TAG ) )
			|| $query->is_search()
			|| $query->is_feed();
		if ( ! $is_stream_context ) {
			return;
		}

		$existing = (array) $query->get( 'meta_query' );
		$existing[] = self::not_hidden_clause();
		$query->set( 'meta_query', $existing );
	}

	private static function not_hidden_clause() {
		return array(
			'relation' => 'OR',
			array(
				'key'     => 'pkwy_stream_hidden',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => 'pkwy_stream_hidden',
				'value'   => '1',
				'compare' => '!=',
			),
		);
	}

	/**
	 * Public REST lists and searches leave hidden streams out, like the site's
	 * own archive and search. Editors still get them: the editor needs the
	 * full set. Reading one stream by its id still works, as its link does.
	 */
	public function rest_exclude_hidden( $args ) {
		if ( current_user_can( 'edit_posts' ) ) {
			return $args;
		}
		$existing           = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array();
		$existing[]         = self::not_hidden_clause();
		$args['meta_query'] = $existing;
		return $args;
	}

	/**
	 * Add a "Hidden?" column to the Stream list table after MUX Status.
	 */
	public function admin_columns_add_hidden( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'pkwy_status' === $k ) {
				$new['pkwy_hidden'] = __( 'Hidden?', 'pkwy-mux' );
			}
		}
		return $new;
	}

	public function admin_columns_render_hidden( $col, $post_id ) {
		if ( 'pkwy_hidden' !== $col ) {
			return;
		}
		$hidden = (string) get_post_meta( $post_id, 'pkwy_stream_hidden', true );
		if ( '1' === $hidden ) {
			echo '<span class="pkwy-mux-pill pkwy-mux-pill--errored">' . esc_html__( 'Hidden', 'pkwy-mux' ) . '</span>';
		} else {
			echo '<span class="pkwy-mux-pill pkwy-mux-pill--ready">' . esc_html__( 'Public', 'pkwy-mux' ) . '</span>';
		}
	}

	public function handle_dismiss_quality_notice() {
		check_admin_referer( 'pkwy_mux_dismiss_quality_notice' );
		if ( ! Capabilities::can_upload() ) {
			wp_die( esc_html__( 'Forbidden', 'pkwy-mux' ) );
		}
		$for     = isset( $_GET['for'] ) ? sanitize_key( $_GET['for'] ) : '';
		$user_id = get_current_user_id();
		if ( $user_id > 0 && in_array( $for, array( 'basic', 'plus', 'premium' ), true ) ) {
			update_user_meta( $user_id, 'pkwy_mux_dismissed_quality_notice_for_' . $for, '1' );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM ) );
		exit;
	}
}
