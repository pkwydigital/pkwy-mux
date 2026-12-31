<?php
/**
 * Stream Playlist CPT.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CPT_Stream_Playlist {

	public function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		$args = array(
			'labels'             => array(
				'name'               => __( 'Stream Playlists', 'pkwy-mux' ),
				'singular_name'      => __( 'Stream Playlist', 'pkwy-mux' ),
				'menu_name'          => __( 'Playlists', 'pkwy-mux' ),
				'add_new'            => __( 'Add New', 'pkwy-mux' ),
				'add_new_item'       => __( 'Add New Playlist', 'pkwy-mux' ),
				'edit_item'          => __( 'Edit Playlist', 'pkwy-mux' ),
				'new_item'           => __( 'New Playlist', 'pkwy-mux' ),
				'view_item'          => __( 'View Playlist', 'pkwy-mux' ),
				'all_items'          => __( 'All Playlists', 'pkwy-mux' ),
				'search_items'       => __( 'Search Playlists', 'pkwy-mux' ),
				'not_found'          => __( 'No playlists found.', 'pkwy-mux' ),
				'not_found_in_trash' => __( 'No playlists found in Trash.', 'pkwy-mux' ),
			),
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => 'edit.php?post_type=' . PKWY_MUX_CPT_STREAM,
			'show_in_rest'       => true,
			'has_archive'        => 'playlists',
			'rewrite'            => array(
				'slug'       => 'playlists',
				'with_front' => false,
			),
			'hierarchical'       => false,
			'capability_type'    => 'post',
			'map_meta_cap'       => true,
			'supports'           => array(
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
		$filtered = apply_filters( 'pkwy_mux_playlist_post_type_args', $args );
		register_post_type( PKWY_MUX_CPT_STREAM_PLAYLIST, is_array( $filtered ) ? $filtered : $args );
	}
}
