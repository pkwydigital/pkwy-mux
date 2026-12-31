<?php
/**
 * Capability helpers — keeps the "any user with upload_files" rule in one place.
 *
 * @package PKWY_MUX
 */

namespace PKWY_MUX;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Capabilities {

	const UPLOAD = 'upload_files';
	const MANAGE = 'manage_options';

	/**
	 * Can the current user upload to MUX / edit Stream meta?
	 */
	public static function can_upload( $user_id = null ) {
		$user_id = $user_id ? (int) $user_id : 0;
		if ( $user_id ) {
			return user_can( $user_id, self::UPLOAD );
		}
		return current_user_can( self::UPLOAD );
	}

	/**
	 * Can the current user change this particular stream? Uploading is not
	 * enough: an Author may upload, but may only edit their own streams.
	 */
	public static function can_edit_stream( $post_id ) {
		return self::can_upload() && current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Can the current user manage plugin settings?
	 */
	public static function can_manage() {
		return current_user_can( self::MANAGE );
	}
}
