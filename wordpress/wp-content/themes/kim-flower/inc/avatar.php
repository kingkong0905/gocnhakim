<?php
/**
 * Profile photo: a photo uploaded in Appearance > Customize wins. Otherwise the photo that the Instagram sync
 * copied into the media library is used.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param string $value Value saved in the Customizer, or '' when none.
 * @return string
 */
function kim_flower_avatar_fallback( $value ) {
	if ( is_string( $value ) && '' !== $value ) {
		return $value;
	}

	$attachment_id = (int) get_option( 'gocnhakim_ig_avatar_id', 0 );
	if ( $attachment_id <= 0 ) {
		return '';
	}

	$url = wp_get_attachment_url( $attachment_id );
	return $url ? $url : '';
}
add_filter( 'theme_mod_kf_avatar', 'kim_flower_avatar_fallback' );
