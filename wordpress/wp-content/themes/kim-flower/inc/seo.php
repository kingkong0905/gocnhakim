<?php
/**
 * SEO for product pages. Gemini stores the SEO title and meta description on each product (_kf_seo_title and
 * _kf_seo_description). This file puts them in the page title and in the head of the page.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page title: the SEO title, followed by the site name. Other pages keep the normal title.
 *
 * @param string $title Title WordPress would use.
 * @return string
 */
function kim_flower_seo_title( $title ) {
	if ( ! is_singular( 'product' ) ) {
		return $title;
	}

	$seo = (string) get_post_meta( get_queried_object_id(), '_kf_seo_title', true );
	if ( '' === $seo ) {
		return $title;
	}

	return $seo . ' | ' . get_bloginfo( 'name' );
}
add_filter( 'pre_get_document_title', 'kim_flower_seo_title' );

/**
 * Meta description and Open Graph tags for product pages.
 */
function kim_flower_seo_head() {
	if ( ! is_singular( 'product' ) ) {
		return;
	}

	$id          = get_queried_object_id();
	$description = (string) get_post_meta( $id, '_kf_seo_description', true );
	if ( '' === $description ) {
		return;
	}

	$title = (string) get_post_meta( $id, '_kf_seo_title', true );
	if ( '' === $title ) {
		$title = get_the_title( $id );
	}
	$image = get_the_post_thumbnail_url( $id, 'large' );

	echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<meta property="og:type" content="product">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
	echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<meta property="og:description" content="' . esc_attr( $description ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<meta property="og:url" content="' . esc_url( get_permalink( $id ) ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	if ( $image ) {
		echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}
add_action( 'wp_head', 'kim_flower_seo_head', 5 );
