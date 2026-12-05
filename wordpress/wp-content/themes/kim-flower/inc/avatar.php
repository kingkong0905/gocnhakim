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

/**
 * Profile photo as an image tag. When the photo comes from the media library, WordPress offers its smaller sizes,
 * so a phone downloads a small copy.
 *
 * @param string $class Classes.
 * @param string $sizes Sizes attribute.
 * @param string $alt   Alt text.
 * @param bool   $first Whether this is the first photo on the page (loaded first).
 * @return string
 */
function kf_avatar_img( $class, $sizes, $alt, $first = false ) {
	$url           = get_theme_mod( 'kf_avatar' );
	$attachment_id = (int) get_option( 'gocnhakim_ig_avatar_id', 0 );
	if ( $attachment_id > 0 && $url && wp_get_attachment_url( $attachment_id ) === $url ) {
		$attr = array(
			'class'   => $class,
			'alt'     => $alt,
			'sizes'   => $sizes,
			'loading' => $first ? 'eager' : 'lazy',
		);
		if ( $first ) {
			$attr['fetchpriority'] = 'high';
		}
		return wp_get_attachment_image( $attachment_id, 'medium', false, $attr );
	}
	return '<img alt="' . esc_attr( $alt ) . '" class="' . esc_attr( $class ) . '" src="' . esc_url( (string) $url ) . '">';
}
