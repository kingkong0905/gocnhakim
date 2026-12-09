<?php
/**
 * Google Tag Manager, Google Analytics 4, Google Ads and click tracking. The IDs are set in Appearance > Customize >
 * Analytics. Nothing is loaded while they are empty.
 *
 * GA4 events: select_item (a click on a product photo), cta_click (a click on Mua ngay, Gọi, Đặt qua Zalo, Xem bó hoa
 * này or a post card), and view_item (a product page view).
 *
 * Google Ads: on product pages, a remarketing page view with the product ID and price. When a conversion label is set,
 * a click on Mua ngay, Gọi or Đặt qua Zalo also sends a conversion with the product price as its value.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return string GA4 measurement ID (G-XXXXXXX), or '' when tracking is off.
 */
function kim_flower_ga_id() {
	$id = trim( (string) kf_text( 'kf_ga_id' ) );
	return preg_match( '/^G-[A-Z0-9]+$/', $id ) ? $id : '';
}

/**
 * @return string Google Ads ID (AW-XXXXXXXXX), or ''.
 */
function kim_flower_ads_id() {
	$id = trim( (string) kf_text( 'kf_ads_id' ) );
	return preg_match( '/^AW-[0-9]+$/', $id ) ? $id : '';
}

/**
 * @return string Google Ads conversion label, or ''.
 */
function kim_flower_ads_label() {
	$label = trim( (string) kf_text( 'kf_ads_label' ) );
	return preg_match( '/^[A-Za-z0-9_-]+$/', $label ) ? $label : '';
}

/**
 * @return string Google Tag Manager container ID (GTM-XXXXXXX), or ''.
 */
function kim_flower_gtm_id() {
	$id = trim( (string) kf_text( 'kf_gtm_id' ) );
	return preg_match( '/^GTM-[A-Z0-9]+$/', $id ) ? $id : '';
}

/**
 * The Google Tag Manager loader, in the page head. It runs before the Google tag below, and it is only output when the
 * container ID is set.
 */
function kim_flower_gtm_head() {
	$id = kim_flower_gtm_id();
	if ( '' === $id ) {
		return;
	}

	echo '<script async src="https://www.googletagmanager.com/gtm.js?id=' . esc_attr( $id ) . '"></script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo "<script>\n  window.dataLayer = window.dataLayer || [];\n  function gtag(){dataLayer.push(arguments);}\n  gtag('js', new Date());\n</script>\n";
}
add_action( 'wp_head', 'kim_flower_gtm_head', 1 );

/**
 * The tags on the site: the GA4 measurement ID and the Google Ads ID, when they are set.
 *
 * @return string[]
 */
function kim_flower_tag_ids() {
	return array_values( array_filter( array( kim_flower_ga_id(), kim_flower_ads_id() ) ) );
}

/**
 * The Google tag, in the page head: the same script as Google's standard snippet, with one config line per tag.
 */
function kim_flower_analytics_head() {
	$ids = kim_flower_tag_ids();
	if ( empty( $ids ) ) {
		return;
	}

	echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $ids[0] ) . '"></script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	$script = "  window.dataLayer = window.dataLayer || [];\n"
		. "  function gtag(){dataLayer.push(arguments);}\n"
		. "  gtag('js', new Date());\n";
	foreach ( $ids as $id ) {
		$script .= "  gtag('config', '" . esc_js( $id ) . "');\n";
	}
	echo "<script>\n" . $script . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_js above.
}
add_action( 'wp_head', 'kim_flower_analytics_head', 2 );

/**
 * The click script, in the footer. Only loaded when a tag is on: Google Analytics, Google Ads or Tag Manager. The
 * conversion settings are passed to it.
 */
function kim_flower_track_assets() {
	if ( empty( kim_flower_tag_ids() ) && '' === kim_flower_gtm_id() ) {
		return;
	}
	wp_enqueue_script(
		'kim-flower-track',
		get_theme_file_uri( 'assets/js/kim-flower-track.js' ),
		array(),
		kim_flower_asset_version( 'assets/js/kim-flower-track.js' ),
		true
	);

	$ads   = kim_flower_ads_id();
	$label = kim_flower_ads_label();
	if ( '' !== $ads && '' !== $label ) {
		wp_add_inline_script(
			'kim-flower-track',
			'window.kfAdsConversion = ' . wp_json_encode( array( 'send_to' => $ads . '/' . $label ) ) . ';',
			'before'
		);
	}
}
add_action( 'wp_enqueue_scripts', 'kim_flower_track_assets' );

/**
 * Data attributes that tell the click script what was clicked.
 *
 * @param string $event        GA4 event name: select_item or cta_click.
 * @param string $cta          Button: buy, call, zalo, view_product. Empty for a plain photo click.
 * @param int    $product_id   Product ID, or 0.
 * @param string $product_name Product name.
 * @param string $list         Where on the page: shop, product_page, post_page, profile, and so on.
 * @param float  $value        Product price in VND, for the Google Ads conversion. 0 when there is no price.
 * @return string Attributes, with a leading space.
 */
function kf_track_attrs( $event, $cta, $product_id, $product_name, $list, $value = 0 ) {
	$attrs = ' data-kf-event="' . esc_attr( $event ) . '" data-kf-list="' . esc_attr( $list ) . '"';
	if ( '' !== $cta ) {
		$attrs .= ' data-kf-cta="' . esc_attr( $cta ) . '"';
	}
	if ( $product_id ) {
		$attrs .= ' data-kf-product-id="' . (int) $product_id . '" data-kf-product-name="' . esc_attr( $product_name ) . '"';
	}
	if ( (float) $value > 0 ) {
		$attrs .= ' data-kf-value="' . esc_attr( (string) (float) $value ) . '"';
	}
	return $attrs;
}

/**
 * Data attributes for a click on a blog post card: a cta_click with the cta "view_post".
 *
 * @param int    $post_id    Post ID.
 * @param string $post_title Post title.
 * @param string $list       Where on the page: blog_list, product_posts, post_related.
 * @return string Attributes, with a leading space.
 */
function kf_track_post_attrs( $post_id, $post_title, $list ) {
	return ' data-kf-event="cta_click" data-kf-cta="view_post" data-kf-list="' . esc_attr( $list ) . '"'
		. ' data-kf-post-id="' . (int) $post_id . '" data-kf-post-title="' . esc_attr( $post_title ) . '"';
}

/**
 * On product pages: the GA4 view_item event (a product without a price is sent without a value), and the Google Ads
 * remarketing page view with the product ID and price.
 */
function kim_flower_product_tracking() {
	$ga  = kim_flower_ga_id();
	$ads = kim_flower_ads_id();
	if ( ( '' === $ga && '' === $ads ) || ! is_singular( 'product' ) || ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	$product = wc_get_product( get_queried_object_id() );
	if ( ! $product ) {
		return;
	}

	$has_price = '' !== (string) $product->get_price();
	$price     = $has_price ? (float) $product->get_price() : 0;
	$scripts   = '';

	if ( '' !== $ga ) {
		$item   = array(
			'item_id'   => (string) $product->get_id(),
			'item_name' => $product->get_name(),
		);
		$params = array(
			'currency' => 'VND',
			'items'    => array( $has_price ? $item + array( 'price' => $price ) : $item ),
		);
		if ( $has_price ) {
			$params['value'] = $price;
		}
		$scripts .= 'window.gtag("event","view_item",' . wp_json_encode( $params ) . ');';
	}

	if ( '' !== $ads ) {
		$remarketing = array(
			'send_to'       => $ads,
			'dynx_itemid'   => (string) $product->get_id(),
			'dynx_pagetype' => 'offerdetail',
		);
		if ( $has_price ) {
			$remarketing['dynx_totalvalue'] = $price;
		}
		$scripts .= 'window.gtag("event","page_view",' . wp_json_encode( $remarketing ) . ');';
	}

	echo '<script>if(typeof window.gtag==="function"){' . $scripts . '}</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode output.
}
add_action( 'wp_footer', 'kim_flower_product_tracking', 5 );
